<?php

namespace App\Modules\WhatsApp\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * A WhatsApp Business number, linked to the commercial who answers on it.
 *
 * provider "meta": Meta's Cloud API directly, with the system-user token from
 * WHATSAPP_ACCESS_TOKEN (phone_number_id required).
 * provider "ycloud": through YCloud (free plan, coexistence) with the account's
 * API key; phone_number_id holds the number's digits (YCloud addresses numbers
 * by E.164, not by Meta id); webhooks reach
 * /api/v1/webhooks/whatsapp/ycloud/{webhook_token}, signed with webhook_secret.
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

    public const PROVIDER_YCLOUD = 'ycloud';

    /** Providers reached with the number's own API key (not the Meta env token). */
    public const BSP_PROVIDERS = [self::PROVIDER_YCLOUD, self::PROVIDER_360DIALOG];

    protected $table = 'whatsapp_numbers';

    protected $fillable = ['provider', 'api_key', 'phone_number_id', 'display_phone', 'label', 'brand', 'user_id'];

    protected $hidden = ['api_key', 'webhook_token', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'webhook_configured_at' => 'datetime',
            'last_webhook_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WhatsAppNumber $number) {
            if ($number->viaBsp() && blank($number->webhook_token)) {
                $number->webhook_token = Str::random(48);
            }
        });
    }

    public function isDialog360(): bool
    {
        return $this->provider === self::PROVIDER_360DIALOG;
    }

    public function isYCloud(): bool
    {
        return $this->provider === self::PROVIDER_YCLOUD;
    }

    /** Reached through a BSP with this number's own API key. */
    public function viaBsp(): bool
    {
        return in_array($this->provider, self::BSP_PROVIDERS, true);
    }

    /** BSP numbers we can send from (an API key is stored). */
    public static function bsp(): Builder
    {
        return static::query()->whereIn('provider', self::BSP_PROVIDERS)->whereNotNull('api_key');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Other commercials who also work this number (they see all its conversations). */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'whatsapp_number_members', 'whatsapp_number_id', 'user_id');
    }

    /**
     * Phone number ids of the numbers a user works (owner or member).
     *
     * @return array<int, string>
     */
    public static function phoneIdsWorkedBy(int $userId): array
    {
        return static::query()
            ->whereNotNull('phone_number_id')
            ->where(fn ($q) => $q->where('user_id', $userId)
                ->orWhereHas('members', fn ($m) => $m->where('users.id', $userId)))
            ->pluck('phone_number_id')->all();
    }

    /**
     * Everyone who answers on a number: its owner and its members.
     *
     * @return array<int, int>
     */
    public static function teamOf(?string $phoneNumberId): array
    {
        if (blank($phoneNumberId)) {
            return [];
        }

        $number = static::with('members:id')->where('phone_number_id', $phoneNumberId)->first();

        if (! $number) {
            return [];
        }

        return collect([$number->user_id])->merge($number->members->pluck('id'))->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
