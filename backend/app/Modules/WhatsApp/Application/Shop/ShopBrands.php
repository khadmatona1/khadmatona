<?php

namespace App\Modules\WhatsApp\Application\Shop;

use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Support\Facades\Cache;

/** Which shop brand a WhatsApp number sells (null = Khadmatona real estate, the default). */
class ShopBrands
{
    public const LABELS = ['fertiman' => 'Fertiman', 'biofert' => 'Biofert'];

    public static function of(Conversation $conversation): ?string
    {
        return self::forNumber($conversation->business_phone_number_id);
    }

    public static function forNumber(?string $phoneNumberId): ?string
    {
        if (blank($phoneNumberId)) {
            return null;
        }

        $brand = Cache::remember('whatsapp-number-brand:'.$phoneNumberId, 300,
            fn () => (string) (WhatsAppNumber::query()->where('phone_number_id', $phoneNumberId)->value('brand') ?? ''));

        if ($brand !== '') {
            return $brand;
        }

        // ECOMZADI's own deployment: every number sells (SHOP_DEFAULT_BRAND).
        $default = (string) config('services.shop.default_brand', '');

        return $default !== '' ? $default : null;
    }

    public static function forget(?string $phoneNumberId): void
    {
        if (filled($phoneNumberId)) {
            Cache::forget('whatsapp-number-brand:'.$phoneNumberId);
        }
    }

    public static function label(string $brand): string
    {
        return self::LABELS[$brand] ?? ucfirst($brand);
    }
}
