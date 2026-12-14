<?php

namespace App\Modules\WhatsApp\Application;

use App\Core\Notification\Notifications\WhatsAppCallbackDue;
use App\Models\User;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Events\ConversationCrmStatusChanged;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Domain\Support\LeadSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * The commercial's pipeline on a WhatsApp conversation: its CRM status and,
 * for "Reporté", the date the customer asked to be called back plus when
 * to remind the commercial (the day before by default).
 */
class CrmService
{
    public const REMIND_MODES = ['veille', 'jour', 'heure'];

    /** "Le jour même" reminds at this time of the callback day (business timezone). */
    private const SAME_DAY_HOUR = 9;

    /**
     * @param  array{status: string, callback_at?: ?string, remind_mode?: ?string, callback_note?: ?string, disqualification_reason?: ?string}  $data
     */
    public function update(Conversation $conversation, array $data, User $user): Conversation
    {
        $from = $conversation->crm_status ?? CrmStatus::Nouveau;
        $to = CrmStatus::from($data['status']);

        $changes = [
            'crm_status' => $to,
            'disqualification_reason' => $to === CrmStatus::Disqualifie ? ($data['disqualification_reason'] ?? null) : null,
        ];
        if ($from !== $to) {
            $changes['crm_status_changed_at'] = now();
        }

        if ($to === CrmStatus::Reporte) {
            $callbackAt = Carbon::parse((string) $data['callback_at']);
            $mode = in_array($data['remind_mode'] ?? null, self::REMIND_MODES, true) ? $data['remind_mode'] : 'veille';
            $changes += [
                'callback_at' => $callbackAt,
                'remind_mode' => $mode,
                'remind_at' => $this->remindAt($callbackAt, $mode),
                'reminded_at' => null,
                'callback_note' => $data['callback_note'] ?? null,
            ];
        } else {
            $changes += ['callback_at' => null, 'remind_mode' => null, 'remind_at' => null, 'reminded_at' => null, 'callback_note' => null];
        }

        $conversation->fill($changes)->save();

        if ($from !== $to) {
            ConversationCrmStatusChanged::dispatch($conversation, $from, $to, $user);
        }

        return $conversation;
    }

    /** When the commercial gets the notification for a callback. */
    public function remindAt(Carbon $callbackAt, string $mode): Carbon
    {
        $tz = (string) config('app.business_timezone', 'UTC');

        $at = match ($mode) {
            'jour' => $callbackAt->copy()->setTimezone($tz)->setTime(self::SAME_DAY_HOUR, 0)->min($callbackAt->copy()->setTimezone($tz)),
            'heure' => $callbackAt->copy()->subHour(),
            default => $callbackAt->copy()->subDay(),
        };

        // A reminder already in the past fires at the next scheduler run.
        return $at->utc();
    }

    /**
     * Counts per CRM status of the conversations the user can see.
     *
     * @return array<string, int>
     */
    public function counts(?User $user, ?int $assignedUserId = null): array
    {
        $rows = Conversation::query()->visibleTo($user)->whereNull('blocked_at')
            ->when($assignedUserId, fn (Builder $q) => $q->where('assigned_user_id', $assignedUserId))
            ->selectRaw('crm_status, COUNT(*) as n')->groupBy('crm_status')->pluck('n', 'crm_status');

        return collect(CrmStatus::values())->mapWithKeys(fn (string $s) => [$s => (int) ($rows[$s] ?? 0)])->all();
    }

    /**
     * Conversations per lead source (meta, google, tiktok, site, direct).
     *
     * @return array<string, int>
     */
    public function sourceCounts(?User $user, ?int $assignedUserId = null): array
    {
        $rows = Conversation::query()->visibleTo($user)->whereNull('blocked_at')
            ->when($assignedUserId, fn (Builder $q) => $q->where('assigned_user_id', $assignedUserId))
            ->selectRaw("COALESCE(lead_source, 'direct') as source, COUNT(*) as n")->groupBy('source')->pluck('n', 'source');

        return collect(LeadSource::SOURCES)->mapWithKeys(fn (string $s) => [$s => (int) ($rows[$s] ?? 0)])->all();
    }

    /** Sends every callback reminder that is due. @return int how many */
    public function sendDueReminders(): int
    {
        $sent = 0;

        Conversation::query()
            ->where('crm_status', CrmStatus::Reporte->value)
            ->whereNotNull('remind_at')
            ->where('remind_at', '<=', now())
            ->whereNull('reminded_at')
            ->chunkById(100, function ($conversations) use (&$sent) {
                foreach ($conversations as $conversation) {
                    // Atomic claim: overlapping scheduler runs never notify twice.
                    $claimed = Conversation::whereKey($conversation->id)->whereNull('reminded_at')->update(['reminded_at' => now()]);
                    if ($claimed !== 1) {
                        continue;
                    }

                    // The assigned commercial and everyone sharing the number.
                    $team = collect([$conversation->assigned_user_id])->merge(WhatsAppNumber::teamOf($conversation->business_phone_number_id))->filter()->unique();
                    $recipients = $team->isNotEmpty()
                        ? User::whereKey($team->all())->where('is_active', true)->get()
                        : collect();
                    if ($recipients->isEmpty()) {
                        $recipients = User::role('Admin')->get();
                    }

                    Notification::send($recipients, new WhatsAppCallbackDue($conversation));
                    $sent++;
                }
            });

        if ($sent > 0) {
            Log::info('whatsapp.callbacks.reminded', ['count' => $sent]);
        }

        return $sent;
    }
}
