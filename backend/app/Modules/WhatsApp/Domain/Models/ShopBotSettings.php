<?php

namespace App\Modules\WhatsApp\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * The shop AI agent's settings for one brand.
 * catalog: [{code, label, price_mad, details}] - the packs the agent may sell, with their prices.
 */
class ShopBotSettings extends Model
{
    protected $table = 'shop_bot_settings';

    protected $fillable = ['brand', 'ai_enabled', 'ai_model', 'ai_cap_mad', 'ai_scope', 'catalog', 'instructions', 'voice_replies', 'voice_id'];

    protected function casts(): array
    {
        return [
            'ai_enabled' => 'boolean',
            'ai_cap_mad' => 'integer',
            'catalog' => 'array',
            'voice_replies' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $s) => Cache::forget(self::cacheKey($s->brand)));
        static::deleted(fn (self $s) => Cache::forget(self::cacheKey($s->brand)));
    }

    private static function cacheKey(string $brand): string
    {
        return 'shop-bot-settings:'.$brand;
    }

    /** The brand's row (cached briefly), or an unsaved default one (agent off). */
    public static function forBrand(string $brand): self
    {
        $attributes = Cache::remember(self::cacheKey($brand), 60, fn () => self::query()->where('brand', $brand)->first()?->getAttributes());

        return $attributes ? (new self)->newFromBuilder($attributes) : new self(['brand' => $brand, 'ai_enabled' => false, 'ai_cap_mad' => 300, 'ai_scope' => 'meta']);
    }

    public static function editable(string $brand): self
    {
        return self::query()->firstOrCreate(['brand' => $brand], ['ai_enabled' => false, 'ai_cap_mad' => 300, 'ai_scope' => 'meta']);
    }

    /** @return list<array{code: string, label: string, price_mad: int, details: string}> */
    public function packs(): array
    {
        return collect($this->catalog ?? [])
            ->filter(fn ($p) => is_array($p) && filled($p['code'] ?? null) && filled($p['label'] ?? null))
            ->map(fn ($p) => [
                'code' => (string) $p['code'],
                'label' => (string) $p['label'],
                'price_mad' => (int) ($p['price_mad'] ?? 0),
                'details' => (string) ($p['details'] ?? ''),
            ])->values()->all();
    }
}
