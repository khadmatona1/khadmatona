<?php

namespace App\Modules\WhatsApp\Application\Shop;

use App\Modules\WhatsApp\Application\Agent\AiBudget;
use App\Modules\WhatsApp\Domain\Models\AiUsage;
use App\Modules\WhatsApp\Domain\Models\ShopBotSettings;

/** The shop agent's monthly cap, per brand, separate from Khadmatona's. */
class ShopBudget
{
    public function __construct(public readonly string $brand) {}

    public function capMad(): int
    {
        return max(0, (int) ShopBotSettings::forBrand($this->brand)->ai_cap_mad);
    }

    public function spentMad(): float
    {
        $micro = (int) AiUsage::query()->where('brand', $this->brand)
            ->where('created_at', '>=', now()->utc()->startOfMonth())->sum('cost_micro_usd');

        return round($micro / 1_000_000 * (float) config('services.whatsapp.ai_agent.usd_to_mad', 10.0), 2);
    }

    public function hasRoom(): bool
    {
        return $this->spentMad() + 0.5 < $this->capMad();
    }

    /** @param  array{input: int, output: int, cache_read: int, cache_write: int}  $usage */
    public function recordTurn(?int $conversationId, string $model, array $usage): void
    {
        $key = collect(array_keys(AiBudget::PRICES))->first(fn (string $m) => str_starts_with($model, $m)) ?? 'claude-opus-5-5';
        [$in, $out, $read, $write] = AiBudget::PRICES[$key];
        $usd = ($usage['input'] * $in + $usage['output'] * $out + $usage['cache_read'] * $read + $usage['cache_write'] * $write) / 1_000_000;

        AiUsage::create([
            'conversation_id' => $conversationId, 'brand' => $this->brand, 'kind' => 'llm', 'model' => $model,
            'input_tokens' => $usage['input'], 'output_tokens' => $usage['output'],
            'cache_read_tokens' => $usage['cache_read'], 'cache_write_tokens' => $usage['cache_write'],
            'cost_micro_usd' => (int) ceil($usd * 1_000_000),
        ]);
    }

    public function recordTranscription(?int $conversationId, int $seconds): void
    {
        $usd = max(1, $seconds) / 60 * (float) config('services.whatsapp.ai_agent.stt_usd_per_minute', 0.01);

        AiUsage::create([
            'conversation_id' => $conversationId, 'brand' => $this->brand, 'kind' => 'stt', 'model' => (string) config('services.elevenlabs.stt_model'),
            'seconds' => $seconds, 'cost_micro_usd' => (int) ceil($usd * 1_000_000),
        ]);
    }

    /** @return array{replies: int, voice_notes: int, conversations: int} this month */
    public function monthCounts(): array
    {
        $base = fn () => AiUsage::query()->where('brand', $this->brand)->where('created_at', '>=', now()->utc()->startOfMonth());
        $rows = $base()->selectRaw('kind, COUNT(*) as n')->groupBy('kind')->pluck('n', 'kind');

        return [
            'replies' => (int) ($rows['llm'] ?? 0),
            'voice_notes' => (int) ($rows['stt'] ?? 0),
            'conversations' => (int) $base()->distinct()->count('conversation_id'),
        ];
    }
}
