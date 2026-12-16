<?php

namespace App\Modules\WhatsApp\Application\Agent;

use App\Modules\WhatsApp\Application\Agent\Concerns\ReadsConversation;
use App\Modules\WhatsApp\Application\Jobs\RunAiAgentReply;
use App\Modules\WhatsApp\Application\LeadBot\FreeMessageAllowance;
use App\Modules\WhatsApp\Application\LeadBot\LeadBot;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use App\Modules\WhatsApp\Domain\Contracts\TextToSpeech;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\BotFile;
use App\Modules\WhatsApp\Domain\Models\BotSettings;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The WhatsApp AI agent: talks with new leads like a person, from the
 * site's real listings, until it books a visit/call or hands over.
 *
 * It runs only when the owner switched it on, a Claude key is set, the
 * month's AI spend is under the cap, and the WhatsApp messages stay free
 * (Meta ad window or monthly free tier). Otherwise the free lead bot (or a
 * person) answers. A commercial writing in the conversation stops it.
 *
 * It never leaves a customer without an answer: a message that arrives while
 * it is still writing gets its own reply, a turn that ends with nothing said
 * (or a technical error) sends a short "the team will call you" message, and
 * a customer nobody answered (old chat, button bot finished, commercial away)
 * is picked up after a few minutes (see takeOverIfUnanswered).
 */
class AiAgent
{
    use ReadsConversation;

    /** Model turns per customer message (tool calls included). */
    private const MAX_TURNS = 6;

    private const HISTORY = 40;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    /** Longer replies, or replies with a link, go out as text. */
    private const MAX_SPOKEN_CHARS = 600;

    /** Voice replies are kept this long for WhatsApp to download, then deleted. */
    private const VOICE_FILE_DAYS = 14;

    public function __construct(
        private readonly AgentBrain $brain,
        private readonly SpeechToText $speech,
        private readonly AgentTools $tools,
        private readonly AgentPrompt $prompt,
        private readonly AiBudget $budget,
        private readonly FreeMessageAllowance $allowance,
        private readonly WhatsAppMessenger $messenger,
        private readonly WhatsAppGateway $gateway,
        private readonly TextToSpeech $voice,
    ) {}

    public function enabled(): bool
    {
        return (bool) BotSettings::current()->ai_enabled && $this->brain->isConfigured();
    }

    public function model(): string
    {
        $model = BotSettings::current()->ai_model ?: (string) config('services.whatsapp.ai_agent.model', 'claude-opus-5-5');

        return array_key_exists($model, AiBudget::MODELS) ? $model : 'claude-opus-5-5';
    }

    public static function scope(): string
    {
        return BotSettings::current()->ai_scope === 'all' ? 'all' : 'meta';
    }

    /** Should the agent (rather than the free bot) answer this new lead? */
    public function takesOver(Conversation $conversation): bool
    {
        if (! $this->enabled() || ! $this->budget->hasRoom() || ! LeadBot::activeNow()) {
            return false; // off, over the cap, or office hours with the bots set to "evening"
        }
        if (self::scope() === 'meta' && $conversation->lead_source !== 'meta') {
            return false;
        }

        return $this->allowance->allows($conversation, 4);
    }

    public function start(Conversation $conversation, Message $inbound): void
    {
        $conversation->forceFill(['bot_step' => 'ai', 'ai_enabled' => true, 'bot_prompted_at' => now(), 'ai_last_inbound_id' => null])->save();
        $this->queue($inbound);
    }

    /**
     * A customer wrote and the agent is not on this chat (old chat, button bot
     * finished or handed off, a commercial answered earlier): if nobody
     * answers within a few minutes, the agent does.
     */
    public function scheduleTakeover(Message $inbound): void
    {
        if (! $this->enabled()) {
            return;
        }

        RunAiAgentReply::dispatch($inbound->conversation_id, $inbound->id, true)
            ->delay(now()->addMinutes(self::takeoverMinutes()));
    }

    /** Minutes before the agent's first answer: 5 at night, longer in office hours. */
    public static function takeoverMinutes(): int
    {
        return LeadBot::outsideOfficeHours()
            ? max(0, (int) config('services.whatsapp.ai_agent.takeover_minutes_evening', 5))
            : max(0, (int) config('services.whatsapp.ai_agent.takeover_minutes_office', 15));
    }

    /** Called by the delayed takeover job; answers only if the customer is still waiting. */
    public function takeOverIfUnanswered(Conversation $conversation, int $inboundId): void
    {
        if ($conversation->bot_step === 'ai' || in_array($conversation->bot_step, LeadBot::ACTIVE_STEPS, true)) {
            return; // the agent or the button bot is already on it
        }
        if ($conversation->blocked_at !== null || $conversation->crm_status === CrmStatus::Disqualifie) {
            return;
        }
        $answered = $conversation->messages()
            ->where('direction', MessageDirection::Outbound->value)
            ->where('id', '>', $inboundId)
            ->exists();
        if ($answered || ! $conversation->isWindowOpen() || ! $this->takesOver($conversation)) {
            return;
        }

        $conversation->forceFill(['bot_step' => 'ai', 'ai_enabled' => true, 'bot_prompted_at' => now(), 'ai_last_inbound_id' => null])->save();
        ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null,
            'body' => "🤖 الإيجنت جاوب الكليان حيت بقى كيتسنى بلا جواب.\nإلا كتبتو انتوما فالمحادثة، كيحبس."]);
        $this->reply($conversation, true);
    }

    /** Answers a few seconds later, so messages sent in a row get one reply. */
    public function queue(Message $inbound): void
    {
        $at = now()->addSeconds(max(0, (int) config('services.whatsapp.ai_agent.debounce_seconds', 6)));

        // A new lead's first answer waits a few minutes (a commercial may still
        // pick it up, and the customer finishes writing); then normal pace.
        $conversation = Conversation::find($inbound->conversation_id);
        $started = $conversation?->bot_prompted_at;
        if ($started !== null) {
            $first = $started->copy()->addMinutes(self::takeoverMinutes());
            $answered = $conversation->messages()
                ->where('direction', MessageDirection::Outbound->value)
                ->where('sender_type', MessageSenderType::Ai->value)
                ->where('created_at', '>=', $started)
                ->exists();
            if (! $answered && $first->gt($at)) {
                $at = $first;
            }
        }

        RunAiAgentReply::dispatch($inbound->conversation_id, $inbound->id)->delay($at);
    }

    public function reply(Conversation $conversation, bool $takeover = false): void
    {
        if ($conversation->bot_step !== 'ai' || ! $conversation->ai_enabled || $conversation->blocked_at !== null) {
            return;
        }
        if (! $this->enabled()) {
            $this->stop($conversation, 'الإيجنت مطفي.');

            return;
        }
        if ($this->staffHasWritten($conversation)) {
            $this->stop($conversation, null);

            return;
        }
        if (! LeadBot::activeNow()) {
            // Morning: the team takes over, with what the agent collected.
            $this->stop($conversation, "الصباح: الفريق كيكمل مع الكليان.\n".$this->summary($conversation));

            return;
        }
        if (! $this->budget->hasRoom()) {
            $this->stop($conversation, 'وصل السقف ديال الشهر ديال الإيجنت.');

            return;
        }
        if (! $this->allowance->allows($conversation, 2)) {
            $this->stop($conversation, 'سالاو الميساجات الفابور ديال الواتساب لهاد الشهر.');

            return;
        }
        if (! $conversation->isWindowOpen()) {
            return;
        }

        $pending = $this->pendingInbound($conversation);
        if ($pending->isEmpty()) {
            return;
        }

        // Read up to here: a message arriving while we write is answered next.
        $conversation->forceFill(['ai_last_inbound_id' => (int) $pending->max('id')])->save();

        $this->transcribe($conversation, $pending);
        $messages = $this->history($conversation, $pending);
        if ($messages === []) {
            return;
        }

        if ($takeover) {
            $messages[array_key_last($messages)]['content'][] = ['type' => 'text', 'text' => '[You are joining this chat now because the customer has been waiting without an answer. Earlier replies on our side were written by the team. Answer the customer\'s last messages directly and kindly; do not introduce yourself at length.]'];
        }

        // A voice note gets a voice note back (the owner's ElevenLabs voice).
        $speak = $pending->contains(fn (Message $m) => $m->type === 'audio') && $this->speaks();
        if ($speak) {
            $messages[array_key_last($messages)]['content'][] = ['type' => 'text', 'text' => '[The customer sent a voice note: your reply will be read aloud as a WhatsApp voice note. Write it to be spoken: Moroccan Darija in Arabic letters, one or two short natural sentences, no emojis, no lists, no links or long numbers.]'];
        }

        $this->converse($conversation, $messages, $speak);
    }

    /** What the agent collected about the customer, for the team's morning note. */
    private function summary(Conversation $conversation): string
    {
        $a = $conversation->bot_answers ?? [];
        $labels = ['name' => 'السمية', 'phone' => 'التيليفون', 'intent' => 'الطلب', 'property_type' => 'النوع', 'zone' => 'الحي / المدينة',
            'budget' => 'الميزانية', 'notes' => 'ملاحظات'];
        $lines = [];
        foreach ($labels as $key => $label) {
            if (filled($a[$key] ?? null)) {
                $lines[] = $label.': '.$a[$key];
            }
        }

        return $lines === [] ? 'ما عطا حتى معلومة.' : implode("\n", $lines);
    }

    /** Whether voice replies are on and an ElevenLabs voice is set. */
    public function speaks(): bool
    {
        $settings = BotSettings::current();

        return $settings->ai_voice_replies !== false && $this->voice->isConfigured($settings->ai_voice_id);
    }

    /** @param  list<array<string, mixed>>  $messages */
    private function converse(Conversation $conversation, array $messages, bool $speak = false): void
    {
        $system = $this->prompt->system();
        $tools = $this->tools->definitions();
        $model = $this->model();
        $said = false;
        $sentBefore = $this->outboundCount($conversation);

        for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
            try {
                $result = $this->brain->respond($model, $system, $messages, $tools);
            } catch (Throwable $e) {
                // The customer still gets an answer; the agent tries again on their next message.
                Log::error('whatsapp.ai_agent.model_failed', ['conversation_id' => $conversation->id, 'error' => $e->getMessage()]);
                $this->fallback($conversation, $said, 'الإيجنت ما خدمش هاد المرة (خطأ تقني)، صيفط للكليان جواب قصير. شوفو المحادثة.');

                return;
            }

            $this->budget->recordTurn($conversation->id, $result->model ?: $model, $result->usage);

            if ($result->refused()) {
                $this->fallback($conversation, $said, 'الإيجنت ما بغاش يجاوب على هاد الطلب، صيفط للكليان جواب قصير. شوفو المحادثة.');

                return;
            }

            if ($result->text !== '') {
                if (! $this->send($conversation, $result->text, $speak)) {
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
                    'content' => $this->tools->run($conversation, $call['name'], $call['input']),
                ];
            }
            $said = $said || $this->outboundCount($conversation) > $sentBefore;
            $messages[] = ['role' => 'assistant', 'content' => $result->assistantContent];
            $messages[] = ['role' => 'user', 'content' => $results];

            if (! $this->budget->hasRoom()) {
                $this->fallback($conversation, $said, null);
                $this->stop($conversation, 'وصل السقف ديال الشهر ديال الإيجنت.');

                return;
            }
        }

        Log::warning('whatsapp.ai_agent.too_many_turns', ['conversation_id' => $conversation->id]);
        $this->fallback($conversation, $said, null);
    }

    private function outboundCount(Conversation $conversation): int
    {
        return $conversation->messages()->where('direction', MessageDirection::Outbound->value)->count();
    }

    /**
     * Never leave the customer without an answer: when the turn ended with
     * nothing said, send a short message that takes their details and says
     * the team will call. Optionally leaves a note for the team.
     */
    private function fallback(Conversation $conversation, bool $said, ?string $note): void
    {
        if ($note !== null) {
            ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => '🤖 '.$note]);
        }
        if ($said) {
            return;
        }

        $known = filled(($conversation->bot_answers ?? [])['name'] ?? null);
        $later = LeadBot::outsideOfficeHours() ? 'غدا فالصباح' : 'قريب';
        $text = $known
            ? "شكرا على الصبر ديالك 🙏 واحد من الفريق ديالنا غادي يتصل بيك {$later} إن شاء الله باش يجاوبك على كلشي."
            : "شكرا على الميساج ديالك 🙏 باش نعاونوك مزيان، خلي لينا سميتك ونمرة التيليفون (إلا ماشي نمرة الواتساب) وشنو باغي بالضبط، وواحد من الفريق ديالنا غادي يتصل بيك {$later} إن شاء الله.";
        $this->send($conversation, $text);
    }

    private function send(Conversation $conversation, string $text, bool $speak = false): bool
    {
        try {
            if ($speak && $this->sendVoice($conversation, $text)) {
                return true;
            }
            $this->messenger->sendText($conversation, mb_substr($text, 0, 4000), MessageSenderType::Ai);

            return true;
        } catch (WhatsAppNotConfiguredException|ConversationWindowClosedException|WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.ai_agent.send_failed', ['conversation_id' => $conversation->id, 'reason' => $e->getMessage()]);
            $this->stop($conversation, null);

            return false;
        }
    }

    /**
     * The reply as a voice note; false (and the caller sends text) when it has
     * a link, is long, or the voice could not be made or sent.
     *
     * @throws WhatsAppNotConfiguredException
     * @throws ConversationWindowClosedException
     */
    private function sendVoice(Conversation $conversation, string $text): bool
    {
        $spoken = trim((string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $text));
        if ($spoken === '' || mb_strlen($spoken) > self::MAX_SPOKEN_CHARS || preg_match('#https?://|www\.#i', $spoken)) {
            return false;
        }

        $audio = $this->voice->speak(SpokenDarija::forVoice($spoken), BotSettings::current()->ai_voice_id);
        if ($audio === null) {
            return false;
        }

        $token = Str::random(48);
        BotFile::create(['token' => $token, 'content' => $audio]);
        $this->pruneVoiceFiles();
        $link = rtrim((string) config('app.frontend_url'), '/').'/api/v1/whatsapp/bot-file/'.$token.'/khadmatona.ogg';

        try {
            $this->messenger->sendVoice($conversation, $link, $text, MessageSenderType::Ai);

            return true;
        } catch (WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.ai_agent.voice_send_failed', ['conversation_id' => $conversation->id, 'reason' => $e->getMessage()]);

            return false;
        }
    }

    private function pruneVoiceFiles(): void
    {
        BotFile::query()
            ->when(BotSettings::current()->pdf_token, fn ($q, $pdf) => $q->where('token', '!=', $pdf))
            ->where('created_at', '<', now()->subDays(self::VOICE_FILE_DAYS))
            ->delete();
    }

    /** A commercial wrote since the agent started (dashboard or phone). */
    private function staffHasWritten(Conversation $conversation): bool
    {
        // Only staff messages sent since the agent took over this chat count
        // (an old chat started by hand keeps its earlier team messages).
        return $conversation->messages()
            ->where('direction', MessageDirection::Outbound->value)
            ->where('sender_type', MessageSenderType::Agent->value)
            ->when($conversation->bot_prompted_at, fn ($q) => $q->where('created_at', '>=', $conversation->bot_prompted_at))
            ->exists();
    }

    /** The agent stops for this conversation; a person (or nobody) continues. */
    private function stop(Conversation $conversation, ?string $reason): void
    {
        $conversation->forceFill(['bot_step' => 'handoff', 'ai_enabled' => false])->save();
        if ($reason !== null) {
            ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => "🤖 الإيجنت حبس\n".$reason]);
        }
    }
}
