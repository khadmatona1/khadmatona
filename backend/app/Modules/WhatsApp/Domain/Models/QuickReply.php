<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A ready-made message ("étiquette") sent in one click, optionally with up to 4 photos or a video. */
class QuickReply extends Model
{
    public const MAX_MEDIA = 4;

    public const COLORS = ['green', 'blue', 'orange', 'purple', 'pink', 'yellow', 'gray'];

    protected $table = 'whatsapp_quick_replies';

    protected $fillable = ['label', 'color', 'body', 'media', 'shared', 'user_id', 'position'];

    protected function casts(): array
    {
        return ['media' => 'array', 'shared' => 'boolean', 'position' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Shared replies plus the user's own; an Admin sees them all. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole('Admin')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('shared', true)->orWhere('user_id', $user->id));
    }

    public function canBeEditedBy(User $user): bool
    {
        return $user->hasRole('Admin') || $this->user_id === $user->id;
    }
}
