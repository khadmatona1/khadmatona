<?php

namespace App\Modules\WhatsApp\Application\Jobs;

use App\Modules\WhatsApp\Application\Agent\AiAgent;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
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
 *
 * With $takeover, it runs minutes later and answers only if nobody (team or
 * bot) has answered the customer by then.
 */
class RunAiAgentReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 180;

    /** Times a job waits again when the previous reply is still being written. */
    private const MAX_REQUEUES = 3;

    public function __construct(
        public readonly int $conversationId,
        public readonly int $inboundId,
        public readonly bool $takeover = false,
        public readonly int $requeues = 0,
    ) {}

    public function handle(AiAgent $agent): void
    {
        try {
            // The previous reply can take a while (tools, photos): wait for it.
            Cache::lock('whatsapp-ai-agent:'.$this->conversationId, 200)->block(150, function () use ($agent) {
                $conversation = Conversation::find($this->conversationId);
                if ($conversation === null) {
                    return;
                }

                $latest = $conversation->messages()->where('direction', MessageDirection::Inbound->value)->max('id');
                if ((int) $latest !== $this->inboundId) {
                    return; // a newer message's job will answer
                }

                $this->takeover
                    ? $agent->takeOverIfUnanswered($conversation, $this->inboundId)
                    : $agent->reply($conversation);
            });
        } catch (LockTimeoutException) {
            // Still busy: try again shortly rather than leave the message unanswered.
            if ($this->requeues < self::MAX_REQUEUES) {
                self::dispatch($this->conversationId, $this->inboundId, $this->takeover, $this->requeues + 1)->delay(now()->addSeconds(20));
            } else {
                Log::error('whatsapp.ai_agent.lock_timeout', ['conversation_id' => $this->conversationId]);
            }
        } catch (Throwable $e) {
            Log::error('whatsapp.ai_agent.failed', ['conversation_id' => $this->conversationId, 'error' => $e->getMessage()]);
        }
    }
}
