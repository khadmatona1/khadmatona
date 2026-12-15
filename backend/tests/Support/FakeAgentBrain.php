<?php

namespace Tests\Support;

use App\Modules\WhatsApp\Application\Agent\AgentTurn;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;

/** Scripted model turns for the AI agent tests; records what the agent sent. */
class FakeAgentBrain implements AgentBrain
{
    public bool $configured = true;

    /** @var list<array{text?: string, tools?: list<array{name: string, input: array<string, mixed>}>, stop?: string}> */
    public array $script = [];

    /** @var list<array{model: string, system: string, messages: array, tools: array}> */
    public array $calls = [];

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    /** @param  list<array{name: string, input: array<string, mixed>}>  $tools */
    public function then(string $text = '', array $tools = [], ?string $stop = null, ?callable $during = null): self
    {
        $this->script[] = ['text' => $text, 'tools' => $tools, 'stop' => $stop, 'during' => $during];

        return $this;
    }

    /** The next call fails (API down, timeout...). */
    public function fails(): self
    {
        $this->script[] = ['fail' => true];

        return $this;
    }

    public function respond(string $model, string $system, array $messages, array $tools): AgentTurn
    {
        $this->calls[] = compact('model', 'system', 'messages', 'tools');
        $step = array_shift($this->script) ?? ['text' => 'OK', 'tools' => []];
        if ($step['fail'] ?? false) {
            throw new \RuntimeException('Claude API unavailable');
        }
        // Something that happens while the model is "thinking" (a customer message arriving...).
        if (isset($step['during'])) {
            ($step['during'])();
        }

        $calls = [];
        foreach ($step['tools'] ?? [] as $i => $tool) {
            $calls[] = ['id' => 'toolu_'.count($this->calls).'_'.$i, 'name' => $tool['name'], 'input' => $tool['input']];
        }

        return new AgentTurn(
            text: (string) ($step['text'] ?? ''),
            toolCalls: $calls,
            assistantContent: [['type' => 'text', 'text' => (string) ($step['text'] ?? '')]],
            stopReason: $step['stop'] ?? ($calls === [] ? 'end_turn' : 'tool_use'),
            usage: ['input' => 3000, 'output' => 200, 'cache_read' => 0, 'cache_write' => 0],
            model: $model,
        );
    }

    /** Every text the agent showed the model in the last call's last user turn. */
    public function lastUserText(): string
    {
        $messages = end($this->calls)['messages'];
        $last = end($messages);

        return collect($last['content'])->where('type', 'text')->pluck('text')->implode("\n");
    }

    /** All tool results the model received in the last call. @return list<string> */
    public function lastToolResults(): array
    {
        $messages = end($this->calls)['messages'];

        return collect($messages)->flatMap(fn ($m) => is_array($m['content']) ? $m['content'] : [])
            ->filter(fn ($b) => is_array($b) && ($b['type'] ?? null) === 'tool_result')->pluck('content')->values()->all();
    }
}
