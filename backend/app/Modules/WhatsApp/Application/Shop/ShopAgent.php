<?php

namespace App\Modules\WhatsApp\Application\Shop;

use App\Modules\WhatsApp\Application\Agent\AiBudget;
use App\Modules\WhatsApp\Application\Agent\Concerns\ReadsConversation;
use App\Modules\WhatsApp\Application\Jobs\RunShopAgentReply;
use App\Modules\WhatsApp\Application\LeadBot\FreeMessageAllowance;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Domain\Models\ShopBotSettings;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The AI salesperson on a shop number (Fertiman, Biofert...): answers new
 * customers 24/7, explains the packs from the owner's facts, and registers
 * the order (Orders module) for the team to confirm by phone.
 *
 * It runs only when the brand's agent is switched on, a Claude key is set,
 * the brand's monthly cap has room and the WhatsApp messages stay free (Meta
 * ad window or monthly free tier). A team member writing in the chat stops it
 * for that customer. It never touches Khadmatona's numbers.
 */
class ShopAgent
{
    use ReadsConversation;

    private const MAX_TURNS = 6;

    private const HISTORY = 40;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    /** A chat where the team wrote this recently is theirs: the agent does not jump in. */
    private const TEAM_RECENT_DAYS = 3;

    private ShopBudget $budget;

    public function __construct(
        private readonly AgentBrain $brain,
        private readonly SpeechToText $speech,
        private readonly ShopTools $tools,
        private readonly ShopPrompt $prompt,
        private readonly FreeMessageAllowance $allowance,
        private readonly WhatsAppMessenger $messenger,
        private readonly WhatsAppGateway $gateway,
    ) {}

    public function enabled(string $brand): bool
    {
        return (bool) ShopBotSettings::forBrand($brand)->ai_enabled && $this->brain->isConfigured();
    }

    public function model(string $brand): string
    {
        $model = ShopBotSettings::forBrand($brand)->ai_model ?: (string) config('services.whatsapp.ai_agent.model', 'claude-opus-5-5');

        return array_key_exists($model, AiBudget::MODELS) ? $model : 'claude-opus-5-5';
    }

    /** A customer wrote on a shop number. */
    public function handle(Message $inbound, string $brand): void
    {
        if ($inbound->direction !== MessageDirection::Inbound || ! $this->enabled($brand)) {
            return;
        }
        $conversation = Conversation::find($inbound->conversation_id);
        if (! $conversation || $conversation->blocked_at !== null || $conversation->crm_status === CrmStatus::Disqualifie) {
            return;
        }

        if ($conversation->bot_step !== 'shop') {
            if (! $this->mayStart($conversation, $brand)) {
                return;
            }
            $conversation->forceFill(['bot_step' => 'shop', 'ai_enabled' => true, 'bot_prompted_at' => now(), 'ai_last_inbound_id' => null])->save();
        } elseif (! $conversation->ai_enabled) {
            return;
        }

        RunShopAgentReply::dispatch($conversation->id, $inbound->id)
            ->delay(now()->addSeconds(max(0, (int) config('services.whatsapp.ai_agent.shop_debounce_seconds', 8))));
    }

    /** Should the agent take a chat it is not on yet? */
    private function mayStart(Conversation $conversation, string $brand): bool
    {
        if (in_array($conversation->bot_step, ['handoff'], true)) {
            return false; // stopped earlier (a team member wrote, or the cap): the team owns it
        }
        if (ShopBotSettings::forBrand($brand)->ai_scope !== 'all' && $conversation->lead_source !== 'meta') {
            return false;
        }
        $teamRecently = $conversation->messages()
            ->where('direction', MessageDirection::Outbound->value)
            ->where('sender_type', '!=', MessageSenderType::Ai->value)
            ->where('created_at', '>=', now()->subDays(self::TEAM_RECENT_DAYS))
            ->exists();
        if ($teamRecently) {
            return false;
        }

        return (new ShopBudget($brand))->hasRoom() && $this->allowance->allows($conversation, 4);
    }

    public function reply(Conversation $conversation): void
    {
        $brand = ShopBrands::of($conversation);
        if ($brand === null || $conversation->bot_step !== 'shop' || ! $conversation->ai_enabled || $conversation->blocked_at !== null) {
            return;
        }
        $this->budget = new ShopBudget($brand);

        if (! $this->enabled($brand)) {
            $this->stop($conversation, 'البوت مطفي.');

            return;
        }
        if ($this->staffHasWritten($conversation)) {
            $this->stop($conversation, null);

            return;
        }
        if (! $this->budget->hasRoom()) {
            $this->stop($conversation, 'وصل السقف ديال الشهر ديال البوت. كملو مع الكليان.');

            return;
        }
        if (! $this->allowance->allows($conversation, 2)) {
            $this->stop($conversation, 'سالاو الميساجات الفابور ديال الواتساب لهاد الشهر. كملو مع الكليان من التيليفون.');

            return;
        }
        if (! $conversation->isWindowOpen()) {
            return;
        }

        $pending = $this->pendingInbound($conversation);
        if ($pending->isEmpty()) {
            return;
        }
        $conversation->forceFill(['ai_last_inbound_id' => (int) $pending->max('id')])->save();

        $this->transcribe($conversation, $pending);
        $messages = $this->history($conversation, $pending);
        if ($messages === []) {
            return;
        }

        $this->converse($conversation, $brand, $messages);
    }

    /** @param  list<array<string, mixed>>  $messages */
    private function converse(Conversation $conversation, string $brand, array $messages): void
    {
        $system = $this->prompt->system($brand);
        $tools = $this->tools->definitions($brand);
        $model = $this->model($brand);
        $said = false;
        $sentBefore = $this->outboundCount($conversation);

        for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
            try {
                $result = $this->brain->respond($model, $system, $messages, $tools);
            } catch (Throwable $e) {
                Log::error('whatsapp.shop_agent.model_failed', ['conversation_id' => $conversation->id, 'error' => $e->getMessage()]);
                $this->fallback($conversation, $said, 'البوت ما خدمش هاد المرة (خطأ تقني). شوفو المحادثة.');

                return;
            }

            $this->budget->recordTurn($conversation->id, $result->model ?: $model, $result->usage);

            if ($result->refused()) {
                $this->fallback($conversation, $said, 'البوت ما بغاش يجاوب على هاد الطلب. شوفو المحادثة.');

                return;
            }

            if ($result->text !== '') {
                if (! $this->send($conversation, $result->text)) {
                    return;
                }
                $said = true;
            }

            if ($result->toolCalls === []) {
                $this->fallback($conversation, $said, null);

                return;
            }

            $results = [];
            foreach ($result->toolCalls as $call) {
                $results[] = [
                    'type' => 'tool_result',
                    'toolUseID' => $call['id'],
                    'content' => $this->tools->run($conversation, $brand, $call['name'], $call['input']),
                ];
            }
            $said = $said || $this->outboundCount($conversation) > $sentBefore;
            $messages[] = ['role' => 'assistant', 'content' => $result->assistantContent];
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        Log::warning('whatsapp.shop_agent.too_many_turns', ['conversation_id' => $conversation->id]);
        $this->fallback($conversation, $said, null);
    }

    private function outboundCount(Conversation $conversation): int
    {
        return $conversation->messages()->where('direction', MessageDirection::Outbound->value)->count();
    }

    /** Never leave the customer without an answer. */
    private function fallback(Conversation $conversation, bool $said, ?string $note): void
    {
        if ($note !== null) {
            ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => '🤖 '.$note]);
        }
        if ($said) {
            return;
        }

        $this->send($conversation, 'شكرا على الميساج ديالك 🙏 واحد من الفريق ديالنا غادي يجاوبك دابا إن شاء الله.');
    }

    private function send(Conversation $conversation, string $text): bool
    {
        try {
            $this->messenger->sendText($conversation, mb_substr($text, 0, 4000), MessageSenderType::Ai);

            return true;
        } catch (WhatsAppNotConfiguredException|ConversationWindowClosedException|WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.shop_agent.send_failed', ['conversation_id' => $conversation->id, 'reason' => $e->getMessage()]);
            $this->stop($conversation, null);

            return false;
        }
    }

    private function staffHasWritten(Conversation $conversation): bool
    {
        return $conversation->messages()
            ->where('direction', MessageDirection::Outbound->value)
            ->where('sender_type', '!=', MessageSenderType::Ai->value)
            ->where('type', '!=', 'template')
            ->when($conversation->bot_prompted_at, fn ($q) => $q->where('created_at', '>=', $conversation->bot_prompted_at))
            ->exists();
    }

    private function stop(Conversation $conversation, ?string $reason): void
    {
        $conversation->forceFill(['bot_step' => 'handoff', 'ai_enabled' => false])->save();
        if ($reason !== null) {
            ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => "🤖 البوت حبس\n".$reason]);
        }
    }
}
