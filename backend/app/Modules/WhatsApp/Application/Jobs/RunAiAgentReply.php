<?php

namespace App\Modules\WhatsApp\Application\Jobs;

use App\Modules\WhatsApp\Application\Agent\AiAgent;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One AI agent reply, a few seconds after the customer's message. If the
 * customer sent another message meanwhile, that message's job answers both.
 */
class RunAiAgentReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly int $conversationId, public readonly int $inboundId) {}

    public function handle(AiAgent $agent): void
    {
        try {
            Cache::lock('whatsapp-ai-agent:'.$this->conversationId, 200)->block(30, function () use ($agent) {
                $conversation = Conversation::find($this->conversationId);
                if ($conversation === null) {
                    return;
                }

                $latest = $conversation->messages()->where('direction', MessageDirection::Inbound->value)->max('id');
                if ((int) $latest !== $this->inboundId) {
                    return; // a newer message's job will answer
                }

                $agent->reply($conversation);
            });
        } catch (Throwable $e) {
            Log::error('whatsapp.ai_agent.failed', ['conversation_id' => $this->conversationId, 'error' => $e->getMessage()]);
        }
    }
}
