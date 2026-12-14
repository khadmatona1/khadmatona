<?php

namespace App\Modules\WhatsApp\Domain\Contracts;

/** Text to a WhatsApp voice note (ElevenLabs in production). */
interface TextToSpeech
{
    public function isConfigured(?string $voiceId = null): bool;

    /** @return string|null Ogg/Opus audio, null when it couldn't speak it */
    public function speak(string $text, ?string $voiceId = null): ?string;

    /** The account's voices, for the owner to pick one. @return list<array{id: string, name: string}> */
    public function voices(): array;
}
