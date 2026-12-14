<?php

namespace App\Modules\WhatsApp\Application\Agent;

/** One model turn, normalized so the agent doesn't depend on the SDK's types. */
final class AgentTurn
{
    /**
     * @param  list<array{id: string, name: string, input: array<string, mixed>}>  $toolCalls
     * @param  mixed  $assistantContent  passed back unchanged as the assistant message's content
     * @param  array{input: int, output: int, cache_read: int, cache_write: int}  $usage
     */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls,
        public readonly mixed $assistantContent,
        public readonly ?string $stopReason,
        public readonly array $usage,
        public readonly string $model,
    ) {}

    public function refused(): bool
    {
        return $this->stopReason === 'refusal';
    }
}
