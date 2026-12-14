<?php

namespace App\Modules\WhatsApp\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** The lead bot's dashboard settings (a single row). See the create_whatsapp_bot_settings migration. */
class BotSettings extends Model
{
    private const CACHE_KEY = 'whatsapp-bot-settings';

    protected $table = 'whatsapp_bot_settings';

    protected $fillable = ['enabled', 'hours', 'texts', 'pdf_send', 'pdf_caption', 'pdf_name', 'pdf_size', 'pdf_token',
        'ai_enabled', 'ai_model', 'ai_cap_mad', 'ai_scope', 'ai_instructions', 'ai_voice_replies', 'ai_voice_id'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'texts' => 'array',
            'pdf_send' => 'boolean',
            'pdf_size' => 'integer',
            'ai_enabled' => 'boolean',
            'ai_voice_replies' => 'boolean',
            'ai_cap_mad' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** The row (cached briefly: the bot reads it on every message), or an unsaved empty one. */
    public static function current(): self
    {
        $attributes = Cache::remember(self::CACHE_KEY, 60, fn () => self::query()->first()?->getAttributes());

        return $attributes ? (new self)->newFromBuilder($attributes) : new self(['pdf_send' => true]);
    }

    public static function editable(): self
    {
        return self::query()->firstOrCreate([], ['pdf_send' => true]);
    }

    /** Public link to the PDF, through the site's /api proxy (the backend has no public domain). */
    public function pdfUrl(): ?string
    {
        if (! $this->hasPdf()) {
            return null;
        }
        $name = Str::slug(pathinfo((string) $this->pdf_name, PATHINFO_FILENAME)) ?: 'khadmatona';

        return rtrim((string) config('app.frontend_url'), '/').'/api/v1/whatsapp/bot-file/'.$this->pdf_token.'/'.$name.'.pdf';
    }

    public function hasPdf(): bool
    {
        return filled($this->pdf_token);
    }
}
