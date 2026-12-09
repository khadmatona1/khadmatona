<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer number whose messages are ignored (spam). */
class BlacklistedNumber extends Model
{
    protected $table = 'whatsapp_blacklist';

    protected $fillable = ['wa_id', 'reason', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function has(string $waId): bool
    {
        return static::where('wa_id', $waId)->exists();
    }
}
