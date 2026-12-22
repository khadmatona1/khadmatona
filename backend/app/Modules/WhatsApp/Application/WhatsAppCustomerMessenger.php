<?php

namespace App\Modules\WhatsApp\Application;

use App\Core\Support\Contracts\CustomerMessenger;
use App\Core\Support\Phone\PhoneNumber;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Support\Facades\Log;

class WhatsAppCustomerMessenger implements CustomerMessenger
{
    public function __construct(
        private readonly ConversationService $conversations,
        private readonly WhatsAppMessenger $messenger,
    ) {}

    public function send(string $phone, string $customerName, string $text, ?array $template = null): string
    {
        $e164 = PhoneNumber::toE164($phone);
        if ($e164 === null) {
            return self::INVALID_PHONE;
        }
        $waId = ltrim($e164, '+');

        try {
            // Whichever of our numbers the customer last wrote to is the one that may answer for free.
            $recent = Conversation::query()->where('wa_id', $waId)->whereNotNull('last_inbound_at')->latest('last_inbound_at')->first();
            if ($recent?->isWindowOpen()) {
                $this->messenger->sendText($recent, $text, MessageSenderType::System);

                return self::SENT;
            }
            if ($template === null) {
                return self::WINDOW_CLOSED;
            }
            $conversation = $recent ?? $this->conversations->findOrCreate($waId, $customerName);
            $this->messenger->sendTemplate($conversation, $template['name'], $template['language'], $template['params'], MessageSenderType::System);

            return self::SENT;
        } catch (WhatsAppNotConfiguredException) {
            return self::NOT_CONFIGURED;
        } catch (ConversationWindowClosedException) {
            return self::WINDOW_CLOSED;
        } catch (WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.customer_message_failed', ['error' => $e->getMessage()]);

            return self::FAILED;
        }
    }
}
