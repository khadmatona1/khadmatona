<?php

namespace App\Modules\WhatsApp\Http\Resources;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'wa_id' => $this->wa_id,
            'phone' => $this->phone,
            'contact_name' => $this->contact_name,
            'lead_id' => $this->lead_id,
            'contact_id' => $this->contact_id,
            'assigned_user_id' => $this->assigned_user_id,
            'assigned_user_name' => $this->whenLoaded('assignedUser', fn () => $this->assignedUser?->name),
            'ai_enabled' => $this->ai_enabled,
            'unread_count' => $this->unread_count,
            'last_message_at' => $this->last_message_at,
            'last_message_preview' => $this->last_message_preview,
            'last_inbound_at' => $this->last_inbound_at,
            // Free-form replies are only allowed while this is true; after
            // it flips, only an approved template can be sent.
            'window_open' => $this->isWindowOpen(),
            'window_expires_at' => $this->windowExpiresAt(),
            'business_phone_number_id' => $this->business_phone_number_id,
            'crm_status' => $this->crm_status?->value ?? 'nouveau',
            'crm_status_changed_at' => $this->crm_status_changed_at,
            'disqualification_reason' => $this->disqualification_reason,
            'callback_at' => $this->callback_at,
            'remind_mode' => $this->remind_mode,
            'remind_at' => $this->remind_at,
            'callback_note' => $this->callback_note,
            'tags' => array_values($this->tags ?? []),
            'lead_source' => $this->lead_source ?? 'direct',
            'property_id' => $this->property_id,
            'property_title' => $this->property_id ? (app(PropertyDirectory::class)->titles([$this->property_id])[$this->property_id] ?? null) : null,
            // The property's public page, to open it from the CRM.
            'property_url' => $this->property_id ? rtrim((string) config('app.frontend_url'), '/').'/properties/'.$this->property_id : null,
            'blocked_at' => $this->blocked_at,
            'created_at' => $this->created_at,
        ];
    }
}
