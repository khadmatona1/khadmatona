<?php

namespace App\Modules\WhatsApp\Application\LeadBot;

use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Enums\MessageStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps the lead bot free. Meta bills every service message sent through the
 * API (since Oct 2026) except: the first 1,000 per number per month, and
 * everything sent to a click-to-WhatsApp ad lead inside its free entry point
 * window. Messages typed in the WhatsApp Business app on the phone are not
 * API messages and cost nothing.
 *
 * This counts, for the current month, the messages that eat into the free
 * tier - bot messages and dashboard replies, outside a free window - so the
 * bot can stop before the tier runs out. It errs on the side of counting.
 */
class FreeMessageAllowance
{
    public function limit(): int
    {
        return max(0, (int) config('services.whatsapp.lead_bot.free_monthly_limit', 900));
    }

    public function used(?string $businessNumber): int
    {
        return Message::query()
            ->join('whatsapp_conversations as c', 'c.id', '=', 'whatsapp_messages.conversation_id')
            ->where('whatsapp_messages.direction', MessageDirection::Outbound->value)
            ->where('whatsapp_messages.type', '!=', 'template')
            ->where('whatsapp_messages.status', '!=', MessageStatus::Failed->value)
            ->where(fn (Builder $q) => $q->where('whatsapp_messages.sender_type', MessageSenderType::Ai->value)
                ->orWhereNotNull('whatsapp_messages.sender_user_id'))
            ->where('whatsapp_messages.created_at', '>=', now()->utc()->startOfMonth())
            ->where(fn (Builder $q) => $q->whereNull('c.free_window_until')
                ->orWhereColumn('whatsapp_messages.created_at', '>', 'c.free_window_until'))
            ->when($businessNumber !== null, fn (Builder $q) => $q->where('c.business_phone_number_id', $businessNumber))
            ->count();
    }

    /** Can the bot send $count more messages in this conversation without being billed? */
    public function allows(Conversation $conversation, int $count = 1): bool
    {
        if ($conversation->inFreeWindow()) {
            return true;
        }

        return $this->used($conversation->business_phone_number_id) + $count <= $this->limit();
    }
}
