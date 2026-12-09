<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A WhatsApp Business number on the Cloud API, linked to the commercial who
 * answers on it. The number from WHATSAPP_PHONE_NUMBER_ID keeps working
 * without a row here.
 */
class WhatsAppNumber extends Model
{
    protected $table = 'whatsapp_numbers';

    protected $fillable = ['phone_number_id', 'display_phone', 'label', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
