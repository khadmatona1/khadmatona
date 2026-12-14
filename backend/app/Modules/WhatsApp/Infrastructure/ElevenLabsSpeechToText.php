<?php

namespace App\Modules\WhatsApp\Infrastructure;

use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** ElevenLabs speech-to-text (Scribe) for WhatsApp voice notes. */
class ElevenLabsSpeechToText implements SpeechToText
{
    private const ENDPOINT = 'https://api.elevenlabs.io/v1/speech-to-text';

    public function isConfigured(): bool
    {
        return filled(config('services.elevenlabs.api_key'));
    }

    public function transcribe(string $audio, string $mime): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $extension = str_contains($mime, 'mpeg') ? 'mp3' : (str_contains($mime, 'mp4') ? 'm4a' : 'ogg');

        try {
            $response = Http::timeout(60)
                ->withHeaders(['xi-api-key' => (string) config('services.elevenlabs.api_key')])
                ->attach('file', $audio, 'voice.'.$extension, ['Content-Type' => $mime])
                ->post(self::ENDPOINT, [
                    'model_id' => (string) config('services.elevenlabs.stt_model', 'scribe_v3'),
                    'numbers_format' => 'digits', // prices and phone numbers as digits
                ]);
        } catch (Throwable $e) {
            Log::warning('whatsapp.ai_agent.stt_failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('whatsapp.ai_agent.stt_failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

            return null;
        }

        $text = trim((string) $response->json('text'));
        $words = (array) $response->json('words', []);
        $last = end($words);
        $seconds = is_array($last) && isset($last['end']) ? (int) ceil((float) $last['end']) : max(1, intdiv(strlen($audio), 2000));

        return $text === '' ? null : ['text' => $text, 'seconds' => $seconds];
    }
}
