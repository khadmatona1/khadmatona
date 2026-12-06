<?php

namespace App\Modules\AdsManager\Application\Listeners;

use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\WhatsApp\Domain\Events\WhatsAppMessageReceived;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every inbound WhatsApp message keeps its prospect up to date; a
 * click-to-WhatsApp message (payload.referral) attributes it to the ad.
 * Never breaks message intake: failures are logged and swallowed.
 */
class RecordWhatsAppAdReferral
{
    public function __construct(private readonly ProspectService $prospects) {}

    public function handle(WhatsAppMessageReceived $event): void
    {
        $message = $event->message;
        try {
            $this->prospects->recordWhatsAppMessage((int) $message->conversation_id, $message->payload, $message->occurred_at ?? now());
        } catch (Throwable $e) {
            Log::warning('ads.prospect.whatsapp_failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }
    }
}
