<?php

namespace App\Modules\WhatsApp\Application\Agent;

use App\Modules\WhatsApp\Domain\Models\AiUsage;
use App\Modules\WhatsApp\Domain\Models\BotSettings;

/**
 * Holds the AI agent under the owner's monthly cap (in MAD). Every Claude
 * turn and transcription is recorded with its estimated cost; once the
 * month's total reaches the cap the agent stops and the free bot takes over.
 * Estimates use the public per-token prices and err on the high side.
 */
class AiBudget
{
    /** USD per million tokens: input, output, cache read, cache write. */
    public const PRICES = [
        'claude-opus-5-5' => [4.0, 20.0, 0.20, 5.0],
        'claude-sonnet-5-5' => [2.0, 10.0, 0.10, 2.5],
        'claude-haiku-5-5' => [0.10, 0.50, 0.01, 0.125],
    ];

    /** Models the owner can pick on the dashboard, best first. */
    public const MODELS = [
        'claude-opus-5-5' => 'Claude Opus 5.5 (le plus intelligent)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (équilibré)',
        'claude-haiku-5-5' => 'Claude Haiku 5.5 (le plus économique)',
    ];

    public function capMad(): int
    {
        return max(0, BotSettings::current()->ai_cap_mad ?? (int) config('services.whatsapp.ai_agent.monthly_cap_mad', 200));
    }

    public function spentMad(): float
    {
        $micro = (int) AiUsage::query()->whereNull('brand')->where('created_at', '>=', now()->utc()->startOfMonth())->sum('cost_micro_usd');

        return round($micro / 1_000_000 * $this->rate(), 2);
    }

    /** Is there room for one more reply (with a small margin)? */
    public function hasRoom(): bool
    {
        return $this->spentMad() + 0.5 < $this->capMad();
    }

    /** @param  array{input: int, output: int, cache_read: int, cache_write: int}  $usage */
    public function recordTurn(?int $conversationId, string $model, array $usage): void
    {
        $key = collect(array_keys(self::PRICES))->first(fn (string $m) => str_starts_with($model, $m)) ?? 'claude-opus-5-5';
        [$in, $out, $read, $write] = self::PRICES[$key];
        $usd = ($usage['input'] * $in + $usage['output'] * $out + $usage['cache_read'] * $read + $usage['cache_write'] * $write) / 1_000_000;

        AiUsage::create([
            'conversation_id' => $conversationId, 'kind' => 'llm', 'model' => $model,
            'input_tokens' => $usage['input'], 'output_tokens' => $usage['output'],
            'cache_read_tokens' => $usage['cache_read'], 'cache_write_tokens' => $usage['cache_write'],
            'cost_micro_usd' => (int) ceil($usd * 1_000_000),
        ]);
    }

    public function recordTranscription(?int $conversationId, int $seconds): void
    {
        $usd = max(1, $seconds) / 60 * (float) config('services.whatsapp.ai_agent.stt_usd_per_minute', 0.01);

        AiUsage::create([
            'conversation_id' => $conversationId, 'kind' => 'stt', 'model' => (string) config('services.elevenlabs.stt_model'),
            'seconds' => $seconds, 'cost_micro_usd' => (int) ceil($usd * 1_000_000),
        ]);
    }

    /** @return array{replies: int, voice_notes: int} this month */
    public function monthCounts(): array
    {
        $rows = AiUsage::query()->whereNull('brand')->where('created_at', '>=', now()->utc()->startOfMonth())
            ->selectRaw('kind, COUNT(*) as n')->groupBy('kind')->pluck('n', 'kind');

        return ['replies' => (int) ($rows['llm'] ?? 0), 'voice_notes' => (int) ($rows['stt'] ?? 0)];
    }

    private function rate(): float
    {
        return (float) config('services.whatsapp.ai_agent.usd_to_mad', 10.0);
    }
}
