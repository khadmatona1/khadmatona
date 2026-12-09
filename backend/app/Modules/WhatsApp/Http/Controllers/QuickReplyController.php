<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\WhatsApp\Application\WhatsAppMediaStore;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\QuickReply;
use App\Modules\WhatsApp\Http\Resources\MessageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * "Étiquettes": ready-made messages the team creates once and sends in one
 * click, with up to 4 photos or videos.
 */
class QuickReplyController
{
    public function __construct(
        private readonly WhatsAppMediaStore $media,
        private readonly WhatsAppMessenger $messenger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $replies = QuickReply::query()->visibleTo($request->user())->with('user:id,name')
            ->orderBy('position')->orderBy('id')->get();

        return ApiResponse::success($replies->map(fn (QuickReply $r) => $this->resource($r, $request))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $reply = QuickReply::create($data + ['user_id' => $request->user()->id, 'position' => (int) QuickReply::max('position') + 1]);

        return ApiResponse::success($this->resource($reply->load('user:id,name'), $request), status: 201);
    }

    public function update(Request $request, QuickReply $quickReply): JsonResponse
    {
        if (! $quickReply->canBeEditedBy($request->user())) {
            throw new AccessDeniedHttpException('Seul son auteur ou un admin peut modifier cette étiquette.');
        }
        $quickReply->update($this->validated($request));

        return ApiResponse::success($this->resource($quickReply->load('user:id,name'), $request));
    }

    public function destroy(Request $request, QuickReply $quickReply): JsonResponse
    {
        if (! $quickReply->canBeEditedBy($request->user())) {
            throw new AccessDeniedHttpException('Seul son auteur ou un admin peut modifier cette étiquette.');
        }
        $quickReply->delete();

        return ApiResponse::success(null);
    }

    /**
     * Sends the étiquette: each photo/video in order (the text as the caption
     * of the first one), or the text alone.
     */
    public function send(Request $request, Conversation $conversation, QuickReply $quickReply): JsonResponse
    {
        Gate::authorize('reply', $conversation);
        abort_unless(QuickReply::query()->visibleTo($request->user())->whereKey($quickReply->id)->exists(), 404);

        $body = $this->fill((string) $quickReply->body, $conversation);
        $items = array_values(array_filter($quickReply->media ?? [], fn ($m) => is_array($m) && $this->media->isValidReference($m)));
        foreach ($items as $item) {
            if (! $this->media->isReady($this->media->normalize($item))) {
                throw ValidationException::withMessages(['media' => 'Une vidéo de cette étiquette est encore en préparation, réessayez dans une minute.']);
            }
        }

        $sent = [];
        if ($items === []) {
            if (trim($body) === '') {
                throw ValidationException::withMessages(['media' => 'Cette étiquette est vide.']);
            }
            $sent[] = $this->messenger->sendText($conversation, $body, MessageSenderType::Agent, $request->user());
        } else {
            foreach ($items as $i => $raw) {
                $item = $this->media->normalize($raw);
                try {
                    $sent[] = $this->messenger->sendMedia(
                        $conversation, $item['kind'], $this->media->sendUrl($item), $i === 0 && trim($body) !== '' ? $body : null, $item,
                        MessageSenderType::Agent, $request->user(),
                    );
                } catch (WhatsAppRequestFailedException $e) {
                    if ($sent === []) {
                        throw $e;
                    }
                    break; // keep what went out; the failed one shows in the thread
                }
            }
        }

        return ApiResponse::success(collect($sent)->map(fn ($m) => (new MessageResource($m->load('senderUser')))->resolve())->values(), status: 201);
    }

    /** {prenom} becomes the customer's first name (WhatsApp profile), if any. */
    private function fill(string $body, Conversation $conversation): string
    {
        $first = trim((string) strtok((string) $conversation->contact_name, ' '));

        return trim(str_replace('{prenom}', $first, $body));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'color' => ['nullable', Rule::in(QuickReply::COLORS)],
            'body' => ['nullable', 'string', 'max:1024'],
            'media' => ['nullable', 'array', 'max:'.QuickReply::MAX_MEDIA],
            'media.*.kind' => ['required', 'in:image,video'],
            'media.*.source' => ['required', 'in:cloudinary,local'],
            'media.*.ref' => ['required', 'string', 'max:200'],
            'shared' => ['nullable', 'boolean'],
        ]);
        $media = [];
        foreach ($data['media'] ?? [] as $item) {
            if (! $this->media->isValidReference($item)) {
                throw ValidationException::withMessages(['media' => 'Un fichier est introuvable, téléversez-le à nouveau.']);
            }
            $media[] = ['kind' => $item['kind'], 'source' => $item['source'], 'ref' => $item['ref']];
        }
        if (trim((string) ($data['body'] ?? '')) === '' && $media === []) {
            throw ValidationException::withMessages(['media' => 'Ajoutez un message ou une photo.']);
        }

        return [
            'label' => $data['label'],
            'color' => $data['color'] ?? 'green',
            'body' => $data['body'] ?? null,
            'media' => $media,
            'shared' => $data['shared'] ?? true,
        ];
    }

    /** @return array<string, mixed> */
    private function resource(QuickReply $reply, Request $request): array
    {
        return [
            'id' => $reply->id,
            'label' => $reply->label,
            'color' => $reply->color,
            'body' => $reply->body,
            'media' => array_map(fn ($m) => $this->media->normalize($m), array_values(array_filter($reply->media ?? [], 'is_array'))),
            'shared' => $reply->shared,
            'author' => $reply->user?->name,
            'can_edit' => $reply->canBeEditedBy($request->user()),
        ];
    }
}
