<?php

namespace App\Modules\WhatsApp\Domain\Contracts;

/** Voice notes to text (ElevenLabs in production). */
interface SpeechToText
{
    public function isConfigured(): bool;

    /**
     * @return array{text: string, seconds: int}|null null when it couldn't transcribe
     */
    public function transcribe(string $audio, string $mime): ?array;
}
