<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\WhatsApp\Application\CrmService;
use App\Modules\WhatsApp\Application\WhatsAppMediaStore;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Http\Resources\ConversationResource;
use App\Modules\WhatsApp\Http\Resources\MessageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The CRM layer on top of the WhatsApp inbox: statuses, callbacks, photos and videos. */
class CrmController
{
    public function __construct(
        private readonly CrmService $crm,
        private readonly WhatsAppMediaStore $media,
        private readonly WhatsAppMessenger $messenger,
    ) {}

    /** Tab counters. An Admin can narrow them to one commercial. */
    public function counts(Request $request): JsonResponse
    {
        $user = $request->user();
        $agent = $user->hasRole('Admin') && $request->filled('assigned_user_id') ? $request->integer('assigned_user_id') : null;

        return ApiResponse::success([
            'counts' => $this->crm->counts($user, $agent),
            'sources' => $this->crm->sourceCounts($user, $agent),
            'statuses' => array_map(fn (CrmStatus $s) => ['value' => $s->value, 'label' => $s->label()], CrmStatus::cases()),
        ]);
    }

    public function updateStatus(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('reply', $conversation);

        $data = $request->validate([
            'status' => ['required', Rule::in(CrmStatus::values())],
            'callback_at' => ['required_if:status,reporte', 'nullable', 'date', 'after:now'],
            'remind_mode' => ['nullable', Rule::in(CrmService::REMIND_MODES)],
            'callback_note' => ['nullable', 'string', 'max:255'],
            'disqualification_reason' => ['nullable', Rule::in(['budget', 'location', 'wrong_number', 'not_interested', 'out_of_service', 'spam', 'other'])],
        ], [
            'callback_at.required_if' => 'Choisissez la date du rappel.',
            'callback_at.after' => 'La date du rappel doit être dans le futur.',
        ]);

        $conversation = $this->crm->update($conversation, $data, $request->user());

        return ApiResponse::success(new ConversationResource($conversation->load('assignedUser')));
    }

    public function uploadTicket(): JsonResponse
    {
        return ApiResponse::success($this->media->uploadTicket());
    }

    /** Local fallback when Cloudinary isn't configured. */
    public function upload(Request $request): JsonResponse
    {
        if ($this->media->usesCloudinary()) {
            throw ValidationException::withMessages(['media' => 'Utilisez le téléversement direct.']);
        }
        $request->validate(['file' => ['required', 'file', 'max:16384', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime']]);

        $item = $this->media->storeLocally($request->file('file'));

        return ApiResponse::success($item + ['preview_url' => $this->media->previewUrl($item)], status: 201);
    }

    /** A photo or video from the composer, with an optional caption. */
    public function sendMedia(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('reply', $conversation);

        $data = $request->validate([
            'media' => ['required', 'array'],
            'media.kind' => ['required', 'in:image,video'],
            'media.source' => ['required', 'in:cloudinary,local'],
            'media.ref' => ['required', 'string', 'max:200'],
            'caption' => ['nullable', 'string', 'max:1024'],
        ]);
        if (! $this->media->isValidReference($data['media'])) {
            throw ValidationException::withMessages(['media' => 'Fichier introuvable, téléversez-le à nouveau.']);
        }
        $item = $this->media->normalize($data['media']);
        if (! $this->media->isReady($item)) {
            throw ValidationException::withMessages(['media' => 'La vidéo est encore en préparation, réessayez dans une minute.']);
        }

        $message = $this->messenger->sendMedia(
            $conversation, $item['kind'], $this->media->sendUrl($item), $data['caption'] ?? null, $item,
            MessageSenderType::Agent, $request->user(),
        );

        return ApiResponse::success(new MessageResource($message->load('senderUser')), status: 201);
    }
}
