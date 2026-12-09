<?php

namespace App\Core\Notification\Notifications;

use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/** A WhatsApp conversation set to "Reporté": time to call the customer back (sent the day before by default). */
class WhatsAppCallbackDue extends Notification implements ShouldQueue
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
            'type' => 'whatsapp_callback_due',
            'conversation_id' => $this->conversation->id,
            'contact_name' => $this->conversation->contact_name,
            'phone' => $this->conversation->phone,
            'callback_at' => $this->conversation->callback_at?->toIso8601String(),
            'note' => $this->conversation->callback_note,
        ];
    }
}
