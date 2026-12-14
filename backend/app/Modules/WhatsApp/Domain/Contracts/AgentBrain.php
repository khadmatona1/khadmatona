<?php

namespace App\Modules\WhatsApp\Domain\Contracts;

use App\Modules\WhatsApp\Application\Agent\AgentTurn;

/**
 * The language model behind the WhatsApp AI agent (Claude in production,
 * a scripted fake in tests). One call = one model turn; the agent runs the
 * tool loop itself.
 */
interface AgentBrain
{
    public function isConfigured(): bool;

    /**
     * @param  list<array<string, mixed>>  $messages  user/assistant turns (assistant content as returned in AgentTurn::$assistantContent)
     * @param  list<array<string, mixed>>  $tools
     */
    public function respond(string $model, string $system, array $messages, array $tools): AgentTurn;
}
