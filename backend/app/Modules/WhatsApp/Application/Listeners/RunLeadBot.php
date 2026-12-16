<?php

namespace App\Modules\WhatsApp\Application\Listeners;

use App\Modules\WhatsApp\Application\LeadBot\LeadBot;
use App\Modules\WhatsApp\Application\Shop\ShopAgent;
use App\Modules\WhatsApp\Application\Shop\ShopBrands;
use App\Modules\WhatsApp\Domain\Events\WhatsAppMessageReceived;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hands every inbound customer message to the right bot: the shop agent on a
 * shop number (Fertiman, Biofert...), otherwise Khadmatona's lead bot (inert
 * unless WHATSAPP_LEAD_BOT_ENABLED). A shop number never gets the real-estate bot.
 */
class RunLeadBot implements ShouldQueue
{
    public function __construct(
        private readonly LeadBot $bot,
        private readonly ShopAgent $shop,
    ) {}

    public function handle(WhatsAppMessageReceived $event): void
    {
        try {
            $conversation = Conversation::find($event->message->conversation_id);
            $brand = $conversation ? ShopBrands::of($conversation) : null;
            if ($brand !== null) {
                $this->shop->handle($event->message, $brand);

                return;
            }

            if (LeadBot::enabled()) {
                $this->bot->handle($event->message);
            }
        } catch (Throwable $e) {
            // Never break message intake; the commercial still sees the message.
            Log::error('whatsapp.lead_bot.failed', ['message_id' => $event->message->id, 'error' => $e->getMessage()]);
        }
    }
}
