<?php

namespace App\Core\Notification\Notifications;

use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/** Admins: a customer has been waiting more than 15 minutes for an answer on WhatsApp. */
class WhatsAppUnanswered extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(private readonly Conversation $conversation) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'whatsapp_unanswered',
            'conversation_id' => $this->conversation->id,
            'contact_name' => $this->conversation->contact_name,
            'phone' => $this->conversation->phone,
            'assigned_user_name' => $this->conversation->assignedUser?->name,
            'waiting_since' => $this->conversation->last_inbound_at?->toIso8601String(),
        ];
    }
}
