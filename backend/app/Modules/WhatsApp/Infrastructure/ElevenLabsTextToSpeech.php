<?php

namespace App\Modules\WhatsApp\Infrastructure;

use App\Modules\WhatsApp\Domain\Contracts\TextToSpeech;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ElevenLabs text-to-speech for the agent's voice replies. Ogg/Opus mono at
 * 32 kbps: WhatsApp shows it as a voice note, and a 30 s reply is ~120 KB.
 * Uses the owner's ElevenLabs credits, not the agent's MAD budget.
 */
class ElevenLabsTextToSpeech implements TextToSpeech
{
    private const ENDPOINT = 'https://api.elevenlabs.io/v1/text-to-speech/';

    public function isConfigured(?string $voiceId = null): bool
    {
        return filled(config('services.elevenlabs.api_key')) && filled($this->voice($voiceId));
    }

    public function speak(string $text, ?string $voiceId = null): ?string
    {
        if (! $this->isConfigured($voiceId)) {
            return null;
        }

        try {
            $response = Http::timeout(60)
                ->withHeaders(['xi-api-key' => (string) config('services.elevenlabs.api_key'), 'Accept' => 'audio/ogg'])
                ->withQueryParameters(['output_format' => (string) config('services.elevenlabs.tts_format', 'opus_48000_32')])
                ->post(self::ENDPOINT.rawurlencode((string) $this->voice($voiceId)), [
                    'text' => $text,
                    'model_id' => (string) config('services.elevenlabs.tts_model', 'eleven_v3'),
                ]);
        } catch (Throwable $e) {
            Log::warning('whatsapp.ai_agent.tts_failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful() || $response->body() === '') {
            Log::warning('whatsapp.ai_agent.tts_failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

            return null;
        }

        return $response->body();
    }

    public function voices(): array
    {
        if (blank(config('services.elevenlabs.api_key'))) {
            return [];
        }

        return Cache::remember('whatsapp.ai_agent.voices', 600, function () {
            try {
                $response = Http::timeout(15)
                    ->withHeaders(['xi-api-key' => (string) config('services.elevenlabs.api_key')])
                    ->get('https://api.elevenlabs.io/v2/voices', ['page_size' => 100]);
            } catch (Throwable) {
                return [];
            }
            if (! $response->successful()) {
                return [];
            }

            return collect((array) $response->json('voices', []))
                ->filter(fn ($v) => is_array($v) && filled($v['voice_id'] ?? null))
                ->map(fn ($v) => ['id' => (string) $v['voice_id'], 'name' => (string) ($v['name'] ?? $v['voice_id'])])
                ->values()->all();
        });
    }

    private function voice(?string $voiceId): ?string
    {
        return filled($voiceId) ? $voiceId : config('services.elevenlabs.voice_id');
    }
}
