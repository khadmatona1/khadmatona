<?php

namespace Tests\Support;

use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;

class FakeSpeechToText implements SpeechToText
{
    public bool $configured = true;

    public ?string $text = 'بغيت نكري شي بارتما فجليز';

    /** @var list<string> */
    public array $received = [];

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function transcribe(string $audio, string $mime): ?array
    {
        $this->received[] = $mime;

        return $this->text === null ? null : ['text' => $this->text, 'seconds' => 12];
    }
}
