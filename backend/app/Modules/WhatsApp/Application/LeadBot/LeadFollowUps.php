<?php

namespace App\Modules\WhatsApp\Application\LeadBot;

use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Customers who stopped answering the lead bot, all free:
 *  - after 1h, then 22h (still inside WhatsApp's 24h window): the bot asks
 *    its question again ("Pas de réponse 1", then "2");
 *  - Meta ad leads still in their free window, if a follow-up template is
 *    configured: one template message on day 2;
 *  - then the conversation goes to "Reporté" with a note so the commercial
 *    follows up from her phone (free) - the bot never pays for a message.
 * Nothing is sent at night; a conversation a commercial already moved in
 * the CRM is left alone.
 */
class LeadFollowUps
{
    private const FIRST_AFTER_HOURS = 1;

    private const SECOND_AFTER_HOURS = 22;

    private const TEMPLATE_AFTER_HOURS = 46;

    private const TASK_AFTER_HOURS = 46;

    private const TASK_AFTER_TEMPLATE_HOURS = 96;

    private const FINAL_STAGE = 9;

    public function __construct(
        private readonly LeadBot $bot,
        private readonly WhatsAppMessenger $messenger,
        private readonly FreeMessageAllowance $allowance,
        private readonly LeadBotTexts $texts,
    ) {}

    /** @return int conversations acted on */
    public function run(): int
    {
        if (! LeadBot::enabled()) {
            return 0;
        }

        $done = 0;
        Conversation::query()
            ->whereIn('bot_step', LeadBot::ACTIVE_STEPS)
            ->whereNull('blocked_at')
            ->whereIn('crm_status', [CrmStatus::Nouveau->value, CrmStatus::PasDeReponse1->value, CrmStatus::PasDeReponse2->value])
            ->whereNotNull('last_inbound_at')
            ->where('last_inbound_at', '<=', now()->subHours(self::FIRST_AFTER_HOURS))
            ->chunkById(100, function ($conversations) use (&$done) {
                foreach ($conversations as $conversation) {
                    Cache::lock('whatsapp-lead-bot:'.$conversation->id, 15)->get(function () use ($conversation, &$done) {
                        $fresh = $conversation->fresh();
                        if ($fresh && in_array($fresh->bot_step, LeadBot::ACTIVE_STEPS, true) && $this->followUp($fresh)) {
                            $done++;
                        }
                    });
                }
            });

        return $done;
    }

    private function followUp(Conversation $c): bool
    {
        // Only when the customer is the one who went quiet after our question.
        if ($c->bot_prompted_at === null || $c->last_inbound_at->gt($c->bot_prompted_at)) {
            return false;
        }

        $silentFor = $c->last_inbound_at->diffInMinutes(now()) / 60;

        return match (true) {
            $c->followup_stage === 0 && $silentFor >= self::FIRST_AFTER_HOURS => $this->remind($c, 1, CrmStatus::PasDeReponse1),
            $c->followup_stage === 1 && $silentFor >= self::SECOND_AFTER_HOURS => $this->remind($c, 2, CrmStatus::PasDeReponse2),
            $c->followup_stage === 2 && $silentFor >= self::TEMPLATE_AFTER_HOURS && $this->canSendTemplate($c) => $this->sendTemplate($c),
            $c->followup_stage === 2 && $silentFor >= self::TASK_AFTER_HOURS => $this->taskForCommercial($c),
            $c->followup_stage === 3 && $silentFor >= self::TASK_AFTER_TEMPLATE_HOURS => $this->taskForCommercial($c),
            default => false,
        };
    }

    /** The bot repeats its current question, inside the free 24h window, never at night. */
    private function remind(Conversation $c, int $stage, CrmStatus $status): bool
    {
        if (! $c->isWindowOpen()) {
            // Too late for a free-form message: skip this reminder.
            $c->forceFill(['followup_stage' => $stage])->save();

            return false;
        }

        if ($this->isQuietTime()) {
            return false; // retried at the next run (morning), if the window is still open
        }

        $c->forceFill(['followup_stage' => $stage, 'crm_status' => $status, 'crm_status_changed_at' => now()])->save();
        $this->bot->ask($c, $c->bot_step, $this->texts->get('reminder'));

        return true;
    }

    private function canSendTemplate(Conversation $c): bool
    {
        return filled(config('services.whatsapp.lead_bot.followup_template'))
            && $c->free_window_until !== null
            && $c->free_window_until->gt(now()->addMinutes(10));
    }

    private function sendTemplate(Conversation $c): bool
    {
        if ($this->isQuietTime()) {
            return false;
        }

        $c->forceFill(['followup_stage' => 3])->save();

        try {
            $this->messenger->sendTemplate(
                $c,
                (string) config('services.whatsapp.lead_bot.followup_template'),
                (string) config('services.whatsapp.lead_bot.followup_template_language', 'ar'),
                [],
                MessageSenderType::Ai,
            );
        } catch (WhatsAppNotConfiguredException|WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.lead_bot.followup_template_failed', ['conversation_id' => $c->id, 'reason' => $e->getMessage()]);

            return $this->taskForCommercial($c);
        }

        return true;
    }

    /** "Reporté" now, with a note: the commercial's existing reminder fires within a minute. */
    private function taskForCommercial(Conversation $c): bool
    {
        $c->forceFill([
            'followup_stage' => self::FINAL_STAGE,
            'crm_status' => CrmStatus::Reporte,
            'crm_status_changed_at' => now(),
            'callback_at' => now(),
            'remind_mode' => 'heure',
            'remind_at' => now(),
            'reminded_at' => null,
            'callback_note' => LeadBotScript::TASK_NOTE,
        ])->save();
        $this->bot->handOff($c);

        return true;
    }

    private function isQuietTime(): bool
    {
        $hour = (int) Carbon::now((string) config('services.whatsapp.lead_bot.timezone', '+01:00'))->format('G');
        $from = (int) config('services.whatsapp.lead_bot.quiet_from', 21);
        $until = (int) config('services.whatsapp.lead_bot.quiet_until', 9);

        return $from > $until ? ($hour >= $from || $hour < $until) : ($hour >= $from && $hour < $until);
    }
}
