<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use App\Modules\WhatsApp\Database\Factories\ConversationFactory;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One thread per customer WhatsApp number. `lead_id`/`contact_id` are bare
 * foreign keys to other business modules (no Eloquent relation -
 * PROJECT_RULES.md §3); `assigned_user_id` is a real relation because User is
 * Core/shared, not a business module.
 *
 * @use HasFactory<ConversationFactory>
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /** WhatsApp's customer-service window: free-form replies allowed for 24h after the customer's last message. */
    public const WINDOW_HOURS = 24;

    protected $table = 'whatsapp_conversations';

    protected $fillable = [
        'wa_id',
        'business_phone_number_id',
        'phone',
        'contact_name',
        'lead_id',
        'contact_id',
        'assigned_user_id',
        'ai_enabled',
        'unread_count',
        'last_message_at',
        'last_inbound_at',
        'last_message_preview',
        'crm_status',
        'crm_status_changed_at',
        'disqualification_reason',
        'callback_at',
        'remind_mode',
        'remind_at',
        'reminded_at',
        'callback_note',
        'tags',
        'property_id',
        'blocked_at',
        'unanswered_alerted_at',
        'bot_step',
        'bot_answers',
        'bot_prompted_at',
        'followup_stage',
        'lead_source',
        'free_window_until',
    ];

    protected function casts(): array
    {
        return [
            'ai_enabled' => 'boolean',
            'unread_count' => 'integer',
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'crm_status' => CrmStatus::class,
            'crm_status_changed_at' => 'datetime',
            'callback_at' => 'datetime',
            'remind_at' => 'datetime',
            'reminded_at' => 'datetime',
            'tags' => 'array',
            'property_id' => 'integer',
            'blocked_at' => 'datetime',
            'unanswered_alerted_at' => 'datetime',
            'bot_answers' => 'array',
            'bot_prompted_at' => 'datetime',
            'ai_last_inbound_id' => 'integer',
            'followup_stage' => 'integer',
            'free_window_until' => 'datetime',
        ];
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ConversationNote::class)->latest();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Admin sees every thread; a Commercial/SeniorCommercial those assigned
     * to them plus every thread on a number they work (shared numbers).
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user?->hasRole('Admin')) {
            return $query;
        }

        if ($user?->hasAnyRole(['Commercial', 'SeniorCommercial'])) {
            $numbers = WhatsAppNumber::phoneIdsWorkedBy($user->id);

            return $query->where(fn (Builder $q) => $q->where('assigned_user_id', $user->id)
                ->when($numbers !== [], fn (Builder $q) => $q->orWhereIn('business_phone_number_id', $numbers)));
        }

        return $query->whereRaw('1 = 0');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** Meta click-to-WhatsApp ad lead still inside its free entry point window. */
    public function inFreeWindow(): bool
    {
        return $this->free_window_until?->isFuture() ?? false;
    }

    public function windowExpiresAt(): ?Carbon
    {
        return $this->last_inbound_at?->copy()->addHours(self::WINDOW_HOURS);
    }

    public function isWindowOpen(): bool
    {
        return $this->windowExpiresAt()?->isFuture() ?? false;
    }

    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }
}
