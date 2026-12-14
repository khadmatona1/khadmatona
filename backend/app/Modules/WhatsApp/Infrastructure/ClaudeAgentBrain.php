<?php

namespace App\Modules\WhatsApp\Infrastructure;

use Anthropic\Client;
use App\Modules\WhatsApp\Application\Agent\AgentTurn;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Claude through the official SDK. Low effort (chat replies), prompt caching
 * on the tools + system prompt, and server-side refusal fallbacks where the
 * model supports them.
 */
class ClaudeAgentBrain implements AgentBrain
{
    private ?Client $client = null;

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.api_key'));
    }

    public function respond(string $model, string $system, array $messages, array $tools): AgentTurn
    {
        $withFallback = ! str_contains($model, 'haiku');

        $response = $this->client()->beta->messages->create(
            maxTokens: 4000,
            messages: $messages,
            model: $model,
            cacheControl: ['type' => 'ephemeral'],
            outputConfig: ['effort' => 'low'],
            system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            tools: $tools,
            fallbacks: $withFallback ? 'default' : null,
            betas: $withFallback ? ['server-side-fallback-2026-07-01'] : null,
        );

        $text = '';
        $calls = [];
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= ($text === '' ? '' : "\n").$block->text;
            } elseif ($block->type === 'tool_use') {
                $input = is_array($block->input) ? $block->input : (json_decode(json_encode($block->input), true) ?: []);
                $calls[] = ['id' => $block->id, 'name' => $block->name, 'input' => $input];
            }
        }

        $usage = $response->usage;

        return new AgentTurn(
            text: trim($text),
            toolCalls: $calls,
            assistantContent: $response->content,
            stopReason: $response->stopReason,
            usage: [
                'input' => (int) $usage->inputTokens,
                'output' => (int) $usage->outputTokens,
                'cache_read' => (int) ($usage->cacheReadInputTokens ?? 0),
                'cache_write' => (int) ($usage->cacheCreationInputTokens ?? 0),
            ],
            model: (string) $response->model,
        );
    }

    private function client(): Client
    {
        return $this->client ??= new Client(
            apiKey: (string) config('services.anthropic.api_key'),
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 60.0]), 'maxRetries' => 2],
        );
    }
}
