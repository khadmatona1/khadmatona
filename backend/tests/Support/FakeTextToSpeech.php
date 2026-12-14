<?php

namespace Tests\Support;

use App\Modules\WhatsApp\Domain\Contracts\TextToSpeech;

class FakeTextToSpeech implements TextToSpeech
{
    public bool $configured = true;

    public bool $fails = false;

    /** @var list<array{text: string, voice: ?string}> */
    public array $spoken = [];

    public function isConfigured(?string $voiceId = null): bool
    {
        return $this->configured;
    }

    public function speak(string $text, ?string $voiceId = null): ?string
    {
        $this->spoken[] = ['text' => $text, 'voice' => $voiceId];

        return $this->fails ? null : 'OggS-fake-opus-audio';
    }

    public function voices(): array
    {
        return [['id' => 'voiceGhalia01', 'name' => 'Ghalia']];
    }
}
