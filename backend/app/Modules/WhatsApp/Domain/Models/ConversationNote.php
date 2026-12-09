<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An internal note on a client: seen by the team only, never sent to the customer. */
class ConversationNote extends Model
{
    protected $table = 'whatsapp_conversation_notes';

    protected $fillable = ['conversation_id', 'user_id', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canBeDeletedBy(User $user): bool
    {
        return $user->hasRole('Admin') || $this->user_id === $user->id;
    }
}
