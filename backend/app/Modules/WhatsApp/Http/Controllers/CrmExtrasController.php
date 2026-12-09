<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Http\ApiResponse;
use App\Modules\WhatsApp\Application\CrmExtrasService;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Models\BlacklistedNumber;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Http\Resources\ConversationResource;
use App\Modules\WhatsApp\Http\Resources\MessageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** CRM extras: tags, linked property, notes, blacklist, team stats, export. */
class CrmExtrasController
{
    public function __construct(private readonly CrmExtrasService $extras) {}

    /** Tags and linked property of a client. */
    public function updateDetails(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('reply', $conversation);

        $data = $request->validate([
            'tags' => ['sometimes', 'array', 'max:12'],
            'tags.*' => ['string', 'max:40'],
            'property_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        if (array_key_exists('tags', $data)) {
            $conversation->tags = array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), $data['tags']))));
        }
        if (array_key_exists('property_id', $data)) {
            $conversation->property_id = $data['property_id'];
        }
        $conversation->save();

        return ApiResponse::success(new ConversationResource($conversation->load('assignedUser')));
    }

    /** Every tag used on the conversations the user can see, for the filter. */
    public function tags(Request $request): JsonResponse
    {
        $tags = Conversation::query()->visibleTo($request->user())->whereNull('blocked_at')->whereNotNull('tags')
            ->pluck('tags')->flatten()->filter()->countBy()->sortDesc();

        return ApiResponse::success($tags->map(fn ($n, $tag) => ['tag' => (string) $tag, 'count' => $n])->values());
    }

    public function notes(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        return ApiResponse::success($conversation->notes()->with('user')->limit(100)->get()
            ->map(fn (ConversationNote $n) => $this->note($n, $request)));
    }

    public function storeNote(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('reply', $conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $note = $conversation->notes()->create(['body' => trim($data['body']), 'user_id' => $request->user()->id]);

        return ApiResponse::success($this->note($note->load('user'), $request), status: 201);
    }

    public function destroyNote(Request $request, ConversationNote $note): JsonResponse
    {
        if (! $note->canBeDeletedBy($request->user())) {
            throw new AccessDeniedHttpException('Seul l’auteur ou un admin peut supprimer cette note.');
        }
        $note->delete();

        return ApiResponse::success(null);
    }

    /** Spam: the number is blacklisted and its messages ignored from now on. */
    public function block(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('reply', $conversation);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->extras->block($conversation, $data['reason'] ?? null, $request->user());

        return ApiResponse::success(new ConversationResource($conversation->refresh()->load('assignedUser')));
    }

    public function blacklist(): JsonResponse
    {
        return ApiResponse::success(BlacklistedNumber::with('user')->latest()->limit(500)->get()->map(fn (BlacklistedNumber $b) => [
            'id' => $b->id,
            'wa_id' => $b->wa_id,
            'reason' => $b->reason,
            'contact_name' => Conversation::where('wa_id', $b->wa_id)->value('contact_name'),
            'blocked_by' => $b->user?->name,
            'created_at' => $b->created_at,
        ]));
    }

    public function unblock(BlacklistedNumber $entry): JsonResponse
    {
        $this->extras->unblock($entry->wa_id);

        return ApiResponse::success(null);
    }

    public function properties(Request $request, PropertyDirectory $properties): JsonResponse
    {
        return ApiResponse::success($properties->search(trim((string) $request->query('search', ''))));
    }

    public function sendProperty(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('reply', $conversation);
        $data = $request->validate(['property_id' => ['required', 'integer', 'min:1']]);

        $messages = $this->extras->sendPropertyCard($conversation, (int) $data['property_id'], $request->user());

        return ApiResponse::success(MessageResource::collection(collect($messages)->each->load('senderUser')), status: 201);
    }

    public function team(Request $request): JsonResponse
    {
        $days = max(1, min(365, $request->integer('days', 30)));

        return ApiResponse::success([
            'days' => $days,
            'agents' => $this->extras->team(now()->subDays($days)->startOfDay(), now()),
        ]);
    }

    /** CSV that Excel opens directly (UTF-8 BOM, « ; » separator). */
    public function export(Request $request): StreamedResponse
    {
        $query = Conversation::query()->whereNull('blocked_at')->with('assignedUser')->orderByDesc('last_message_at')
            ->when($request->filled('assigned_user_id'), fn ($q) => $q->where('assigned_user_id', $request->integer('assigned_user_id')))
            ->when(in_array($request->query('crm_status'), CrmStatus::values(), true), fn ($q) => $q->where('crm_status', $request->query('crm_status')));

        $properties = app(PropertyDirectory::class);
        $date = fn (?Carbon $d) => $d?->timezone(config('app.business_timezone', 'UTC'))->format('d/m/Y H:i') ?? '';

        return response()->streamDownload(function () use ($query, $properties, $date) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nom', 'Téléphone', 'Statut', 'Motif', 'Rappel', 'Note du rappel', 'Tags', 'Commerciale', 'Bien', 'Premier contact', 'Dernier message', 'Aperçu'], ';');
            $query->chunk(500, function ($rows) use ($out, $properties, $date) {
                $titles = $properties->titles($rows->pluck('property_id')->filter()->unique()->values()->all());
                foreach ($rows as $c) {
                    fputcsv($out, [
                        $c->contact_name,
                        $c->phone ?? '+'.$c->wa_id,
                        $c->crm_status?->label() ?? 'Nouveau message',
                        $c->disqualification_reason,
                        $date($c->callback_at),
                        $c->callback_note,
                        implode(', ', $c->tags ?? []),
                        $c->assignedUser?->name,
                        $c->property_id ? ($titles[$c->property_id] ?? '') : '',
                        $date($c->created_at),
                        $date($c->last_message_at),
                        $c->last_message_preview,
                    ], ';');
                }
            });
            fclose($out);
        }, 'crm-whatsapp-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function note(ConversationNote $note, Request $request): array
    {
        return [
            'id' => $note->id,
            'body' => $note->body,
            'author' => $note->user?->name,
            'can_delete' => $note->canBeDeletedBy($request->user()),
            'created_at' => $note->created_at,
        ];
    }
}
