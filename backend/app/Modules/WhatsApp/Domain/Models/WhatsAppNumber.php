<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A WhatsApp Business number, linked to the commercial who answers on it.
 *
 * provider "meta": Meta's Cloud API directly, with the system-user token from
 * WHATSAPP_ACCESS_TOKEN (phone_number_id required).
 * provider "360dialog": through 360dialog (coexistence with the WhatsApp
 * Business app on the phone), with this number's own API key; webhooks reach
 * /api/v1/webhooks/whatsapp/360dialog/{webhook_token}. phone_number_id is
 * filled from the first webhook.
 *
 * The number from WHATSAPP_PHONE_NUMBER_ID keeps working without a row here.
 */
class WhatsAppNumber extends Model
{
    public const PROVIDER_META = 'meta';

    public const PROVIDER_360DIALOG = '360dialog';

    protected $table = 'whatsapp_numbers';

    protected $fillable = ['provider', 'api_key', 'phone_number_id', 'display_phone', 'label', 'user_id'];

    protected $hidden = ['api_key', 'webhook_token'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'webhook_configured_at' => 'datetime',
            'last_webhook_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WhatsAppNumber $number) {
            if ($number->isDialog360() && blank($number->webhook_token)) {
                $number->webhook_token = Str::random(48);
            }
        });
    }

    public function isDialog360(): bool
    {
        return $this->provider === self::PROVIDER_360DIALOG;
    }

    /** A 360dialog number we can send from (an API key is stored). */
    public static function dialog360(): Builder
    {
        return static::query()->where('provider', self::PROVIDER_360DIALOG)->whereNotNull('api_key');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
