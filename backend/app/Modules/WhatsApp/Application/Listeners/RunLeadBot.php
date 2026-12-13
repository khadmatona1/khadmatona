<?php

namespace App\Modules\WhatsApp\Application\Listeners;

use App\Modules\WhatsApp\Application\LeadBot\LeadBot;
use App\Modules\WhatsApp\Domain\Events\WhatsAppMessageReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Hands every inbound customer message to the lead bot (inert unless WHATSAPP_LEAD_BOT_ENABLED). */
class RunLeadBot implements ShouldQueue
{
    public function __construct(private readonly LeadBot $bot) {}

    public function handle(WhatsAppMessageReceived $event): void
    {
        if (! LeadBot::enabled()) {
            return;
        }

        try {
            $this->bot->handle($event->message);
        } catch (Throwable $e) {
            // Never break message intake; the commercial still sees the message.
            Log::error('whatsapp.lead_bot.failed', ['message_id' => $event->message->id, 'error' => $e->getMessage()]);
        }
    }
}
