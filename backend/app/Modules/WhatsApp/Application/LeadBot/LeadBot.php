<?php

namespace App\Modules\WhatsApp\Application\LeadBot;

use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The lead bot: when a NEW customer writes, it asks with buttons whether they
 * want to buy, rent or sell, the property type, the area, the budget and
 * their name, then writes it all on the conversation (tags + an internal
 * note) for the commercial. It records the lead's source (Meta ad, Google,
 * site, TikTok) from the first message.
 *
 * It never takes over an existing conversation, steps aside as soon as a
 * commercial writes (dashboard or phone), when the customer sends a voice
 * note/photo, or after a second answer it can't understand. It stays free:
 * see FreeMessageAllowance.
 */
class LeadBot
{
    /** Steps where the bot is waiting for an answer. */
    public const ACTIVE_STEPS = ['intent', 'type', 'zone', 'zone_text', 'budget', 'name'];

    /** Meta's free entry point window for click-to-WhatsApp ad leads (Meta allows up to 7 days; 72h is the safe floor). */
    public const FREE_WINDOW_HOURS = 72;

    /** Messages from the same first burst that still make a conversation "new". */
    private const BURST_MINUTES = 5;

    /** Messages a full run can need (questions + thanks + 2 reminders). */
    private const RUN_BUDGET = 8;

    public function __construct(
        private readonly WhatsAppMessenger $messenger,
        private readonly FreeMessageAllowance $allowance,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('services.whatsapp.lead_bot.enabled', false);
    }

    public function handle(Message $inbound): void
    {
        if (! self::enabled() || $inbound->direction !== MessageDirection::Inbound) {
            return;
        }

        Cache::lock('whatsapp-lead-bot:'.$inbound->conversation_id, 15)->block(10, function () use ($inbound) {
            $conversation = Conversation::find($inbound->conversation_id);
            if ($conversation && $conversation->blocked_at === null) {
                $this->step($conversation, $inbound);
            }
        });
    }

    private function step(Conversation $conversation, Message $inbound): void
    {
        if ($conversation->bot_step === null) {
            if (! self::activeNow()) {
                return; // office hours and the bot is evening-only: the team answers
            }
            $this->start($conversation, $inbound);

            return;
        }

        if (! in_array($conversation->bot_step, self::ACTIVE_STEPS, true)) {
            return; // done, handed off or off
        }

        // A commercial already answered: the bot steps aside.
        if ($this->staffHasWritten($conversation)) {
            $this->handOff($conversation);

            return;
        }

        // A message sent before our question arrived (customer typing two messages in a row).
        if ($conversation->bot_prompted_at && $inbound->occurred_at && $inbound->occurred_at->lt($conversation->bot_prompted_at)) {
            return;
        }

        // The customer is talking again: reset the no-answer follow-ups.
        $reset = ['followup_stage' => 0];
        if (in_array($conversation->crm_status, [CrmStatus::PasDeReponse1, CrmStatus::PasDeReponse2], true)) {
            $reset += ['crm_status' => CrmStatus::Nouveau, 'crm_status_changed_at' => now()];
        }
        $conversation->fill($reset)->save();

        if (! in_array($inbound->type, ['text', 'interactive', 'button'], true)) {
            $this->handOff($conversation); // voice note, photo, location... a human answers

            return;
        }

        $this->answer($conversation, $inbound);
    }

    private function start(Conversation $conversation, Message $inbound): void
    {
        // New = we never wrote to them and they had not written before. Messages
        // arriving in the same burst (a customer sending two at once) still count as new.
        $since = ($inbound->occurred_at ?? now())->copy()->subMinutes(self::BURST_MINUTES);
        $isNew = ! $conversation->messages()->where('id', '!=', $inbound->id)
            ->where(fn ($q) => $q->where('direction', MessageDirection::Outbound->value)->orWhere('occurred_at', '<', $since))
            ->exists();
        if (! $isNew) {
            $conversation->forceFill(['bot_step' => 'off'])->save();

            return;
        }

        $referral = is_array($inbound->payload['referral'] ?? null);
        $source = $this->detectSource((string) $inbound->body, $referral);
        $conversation->fill([
            'lead_source' => $source,
            'free_window_until' => $referral ? ($inbound->occurred_at ?? now())->copy()->addHours(self::FREE_WINDOW_HOURS) : null,
            'bot_answers' => [],
            'followup_stage' => 0,
        ])->save();

        if (! $this->allowance->allows($conversation, self::RUN_BUDGET)) {
            Log::info('whatsapp.lead_bot.free_tier_exhausted', ['conversation_id' => $conversation->id]);
            $conversation->forceFill(['bot_step' => 'off'])->save();
            $this->addTags($conversation, [LeadBotScript::SOURCES[$source][1]]);

            return;
        }

        $this->ask($conversation, 'intent');
    }

    private function answer(Conversation $conversation, Message $inbound): void
    {
        $answers = $conversation->bot_answers ?? [];
        $replyId = (string) ($inbound->payload['reply_id'] ?? '');
        $text = trim((string) $inbound->body);
        $step = $conversation->bot_step;

        $value = match ($step) {
            'intent' => $this->pick(LeadBotScript::INTENTS, $replyId, $text, LeadBotScript::INTENT_WORDS),
            'type' => $this->pick(LeadBotScript::TYPES, $replyId, $text, LeadBotScript::TYPE_WORDS),
            'zone' => $this->pick(LeadBotScript::ZONES, $replyId, $text) ?? ($text !== '' ? 'text:'.$text : null),
            'budget' => $this->pick($this->budgets($answers), $replyId, $text) ?? ($text !== '' ? 'text:'.$text : null),
            'zone_text' => $text !== '' ? Str::limit($text, 60, '') : null,
            'name' => $text !== '' ? Str::limit($text, 80, '') : null,
            default => null,
        };

        // "Bchhal?" mid-way: the team gives prices; take the contact now.
        if ($value === null && $step !== 'name' && $this->asksPrice($text)) {
            unset($answers['_retry']);
            $conversation->fill(['bot_answers' => $answers])->save();
            if ($this->send($conversation, LeadBotScript::PRICE_ASKED, null)) {
                $conversation->fill(['bot_step' => 'name', 'bot_prompted_at' => now()])->save();
            }

            return;
        }

        if ($value === null) {
            if (($answers['_retry'] ?? null) === $step) {
                $this->handOff($conversation);

                return;
            }
            $answers['_retry'] = $step;
            $conversation->fill(['bot_answers' => $answers])->save();
            $this->ask($conversation, $step, LeadBotScript::RETRY);

            return;
        }

        unset($answers['_retry']);
        $key = $step === 'zone_text' ? 'zone' : $step;
        $answers[$key] = $value === 'other' && $step === 'zone' ? null : $value;
        $conversation->fill(['bot_answers' => $answers])->save();

        $next = match ($step) {
            'intent' => 'type',
            'type' => 'zone',
            'zone' => $value === 'other' ? 'zone_text' : ($answers['intent'] === 'sell' ? 'name' : 'budget'),
            'zone_text' => $answers['intent'] === 'sell' ? 'name' : 'budget',
            'budget' => 'name',
            default => 'done',
        };

        if ($next === 'done') {
            $this->finish($conversation);

            return;
        }

        $this->ask($conversation, $next);
    }

    /**
     * Sends the question for $step (optionally prefixed, e.g. a reminder) and
     * moves the conversation to it. Returns false when it couldn't be sent.
     */
    public function ask(Conversation $conversation, string $step, string $prefix = ''): bool
    {
        if (! $this->allowance->allows($conversation)) {
            $this->handOff($conversation);

            return false;
        }

        $answers = $conversation->bot_answers ?? [];
        $intent = $answers['intent'] ?? 'buy';

        [$interactive, $preview] = match ($step) {
            'intent' => $this->buttons($prefix === '' ? LeadBotScript::WELCOME : $prefix.LeadBotScript::ASK_INTENT, LeadBotScript::INTENTS),
            'type' => $this->list($prefix.($intent === 'sell' ? LeadBotScript::ASK_TYPE_SELL : LeadBotScript::ASK_TYPE), LeadBotScript::TYPES),
            'zone' => $this->list($prefix.($intent === 'sell' ? LeadBotScript::ASK_ZONE_SELL : LeadBotScript::ASK_ZONE), LeadBotScript::ZONES),
            'budget' => $this->list($prefix.($intent === 'rent' ? LeadBotScript::ASK_BUDGET_RENT : LeadBotScript::ASK_BUDGET_BUY), $this->budgets($answers)),
            'zone_text' => [null, $prefix.LeadBotScript::ASK_ZONE_TEXT],
            default => [null, $prefix.LeadBotScript::ASK_NAME],
        };

        if (! $this->send($conversation, $preview, $interactive)) {
            return false;
        }

        $conversation->fill(['bot_step' => $step, 'bot_prompted_at' => now()])->save();

        return true;
    }

    private function finish(Conversation $conversation): void
    {
        $answers = $conversation->bot_answers ?? [];
        // "Ahmed 0612345678" -> greet "Ahmed".
        $name = trim(preg_replace('/[+\d][\d\s.\-]{5,}/u', ' ', (string) ($answers['name'] ?? '')) ?? '');
        $name = Str::limit(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 30, '');
        $evening = self::outsideOfficeHours();
        $thanks = $name !== ''
            ? sprintf($evening ? LeadBotScript::DONE_EVENING : LeadBotScript::DONE, $name)
            : ($evening ? LeadBotScript::DONE_EVENING_NO_NAME : LeadBotScript::DONE_NO_NAME);

        $this->send($conversation, $thanks, null);
        $conversation->forceFill(['bot_step' => 'done'])->save();
        $this->writeUp($conversation);
    }

    /** The bot stops; whatever it collected goes on the conversation. */
    public function handOff(Conversation $conversation): void
    {
        $conversation->forceFill(['bot_step' => 'handoff'])->save();
        $this->writeUp($conversation);
    }

    /** Tags + one internal note summarising the answers, for the commercial. */
    private function writeUp(Conversation $conversation): void
    {
        $a = $conversation->bot_answers ?? [];
        $label = fn (array $set, ?string $id) => $id === null ? null : (str_starts_with($id, 'text:') ? substr($id, 5) : ($set[$id][0] ?? $id));
        $tag = fn (array $set, ?string $id, int $i) => $id !== null && isset($set[$id]) ? $set[$id][$i] : null;
        $budgets = $this->budgets($a);
        $source = $conversation->lead_source ?? 'direct';

        $this->addTags($conversation, [
            $tag(LeadBotScript::INTENTS, $a['intent'] ?? null, 1),
            $tag(LeadBotScript::TYPES, $a['type'] ?? null, 1),
            $tag(LeadBotScript::ZONES, $a['zone'] ?? null, 1),
            $tag($budgets, $a['budget'] ?? null, 2),
            LeadBotScript::SOURCES[$source][1] ?? null,
        ]);

        $lines = array_filter([
            'الطلب' => $label(LeadBotScript::INTENTS, $a['intent'] ?? null),
            'النوع' => $label(LeadBotScript::TYPES, $a['type'] ?? null),
            'الحي' => $label(LeadBotScript::ZONES, $a['zone'] ?? null),
            'الميزانية' => $label($budgets, $a['budget'] ?? null),
            'السمية / التيليفون' => $a['name'] ?? null,
        ]);

        if ($lines === []) {
            return;
        }

        $body = "🤖 معلومات من البوت\n";
        foreach ($lines as $k => $v) {
            $body .= "{$k}: {$v}\n";
        }
        $body .= 'المصدر: '.(LeadBotScript::SOURCES[$source][0] ?? $source);
        if ($conversation->bot_step === 'handoff') {
            $body .= "\n(ما كملش الأسئلة)";
        }

        ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => $body]);
    }

    /** @param  array<int, ?string>  $tags */
    private function addTags(Conversation $conversation, array $tags): void
    {
        $merged = collect($conversation->tags ?? [])->merge(array_filter($tags))->unique()->values()->all();
        $conversation->forceFill(['tags' => $merged])->save();
    }

    /** @param  array<string, mixed>|null  $interactive */
    private function send(Conversation $conversation, string $preview, ?array $interactive): bool
    {
        try {
            $interactive
                ? $this->messenger->sendInteractive($conversation, $preview, $interactive, MessageSenderType::Ai)
                : $this->messenger->sendText($conversation, $preview, MessageSenderType::Ai);

            return true;
        } catch (WhatsAppNotConfiguredException|ConversationWindowClosedException|WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.lead_bot.send_failed', ['conversation_id' => $conversation->id, 'reason' => $e->getMessage()]);
            $conversation->forceFill(['bot_step' => 'handoff'])->save();

            return false;
        }
    }

    /** A commercial wrote since the bot started (dashboard or phone). */
    private function staffHasWritten(Conversation $conversation): bool
    {
        $firstBotMessageId = $conversation->messages()->where('sender_type', MessageSenderType::Ai->value)->min('id');

        return $conversation->messages()
            ->where('direction', MessageDirection::Outbound->value)
            ->where('sender_type', MessageSenderType::Agent->value)
            ->when($firstBotMessageId, fn ($q) => $q->where('id', '>', $firstBotMessageId))
            ->exists();
    }

    private function asksPrice(string $text): bool
    {
        $tokens = preg_split('/\s+/u', $this->normalize($text)) ?: [];

        return array_intersect($tokens, array_map(fn ($w) => $this->normalize($w), LeadBotScript::PRICE_WORDS)) !== [];
    }

    /** Evening/night (local time): nobody calls before the morning. */
    public static function outsideOfficeHours(): bool
    {
        $hour = (int) now((string) config('services.whatsapp.lead_bot.timezone', '+01:00'))->format('G');

        return $hour >= (int) config('services.whatsapp.lead_bot.office_closes', 19) || $hour < (int) config('services.whatsapp.lead_bot.office_opens', 9);
    }

    /** When the bot greets new customers: all day, or only outside office hours. */
    public static function activeNow(): bool
    {
        return config('services.whatsapp.lead_bot.hours', 'always') !== 'evening' || self::outsideOfficeHours();
    }

    private function detectSource(string $body, bool $referral): string
    {
        if ($referral) {
            return 'meta';
        }

        if (preg_match('/REF\s*:\s*([A-Z]+)/i', $body, $m)) {
            return match (strtoupper($m[1])) {
                'GG', 'GOOGLE' => 'google',
                'SITE', 'WEB' => 'site',
                'TT', 'TIKTOK' => 'tiktok',
                'META', 'FB', 'IG' => 'meta',
                default => 'direct',
            };
        }

        return 'direct';
    }

    /**
     * The choice id from a tapped button/row, or from typed text that clearly
     * names exactly one choice.
     *
     * @param  array<string, array<int, ?string>>  $choices
     * @param  array<string, list<string>>  $words
     */
    private function pick(array $choices, string $replyId, string $text, array $words = []): ?string
    {
        if ($replyId !== '' && isset($choices[$replyId])) {
            return $replyId;
        }

        $normalized = $this->normalize($text);
        if ($normalized === '') {
            return null;
        }

        $tokens = preg_split('/\s+/u', $normalized) ?: [];
        $hits = [];
        foreach ($choices as $id => $choice) {
            $labels = array_filter([$choice[0] ?? null, $choice[1] ?? null]);
            foreach ($labels as $l) {
                if ($this->normalize($l) === $normalized) {
                    return $id;
                }
            }
            foreach ($words[$id] ?? [] as $w) {
                if (in_array($this->normalize($w), $tokens, true)) {
                    $hits[$id] = true;
                }
            }
        }

        return count($hits) === 1 ? array_key_first($hits) : null;
    }

    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    private function budgets(array $answers): array
    {
        return ($answers['intent'] ?? null) === 'rent' ? LeadBotScript::BUDGETS_RENT : LeadBotScript::BUDGETS_BUY;
    }

    /**
     * @param  array<string, array<int, ?string>>  $choices
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function buttons(string $body, array $choices): array
    {
        $buttons = [];
        foreach ($choices as $id => $c) {
            $buttons[] = ['type' => 'reply', 'reply' => ['id' => $id, 'title' => mb_substr($c[0], 0, 20)]];
        }

        return [
            ['type' => 'button', 'body' => ['text' => $body], 'action' => ['buttons' => $buttons]],
            $body."\n".collect($choices)->map(fn ($c) => '• '.$c[0])->implode("\n"),
        ];
    }

    /**
     * @param  array<string, array<int, ?string>>  $choices
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function list(string $body, array $choices): array
    {
        $rows = [];
        foreach ($choices as $id => $c) {
            $row = ['id' => $id, 'title' => mb_substr($c[0], 0, 24)];
            // Budgets carry a description (index 1) and a tag (index 2).
            if (count($c) === 3) {
                $row['description'] = mb_substr((string) $c[1], 0, 72);
            }
            $rows[] = $row;
        }

        return [
            ['type' => 'list', 'body' => ['text' => $body], 'action' => ['button' => LeadBotScript::LIST_BUTTON, 'sections' => [['title' => 'KHADMATONA', 'rows' => $rows]]]],
            $body."\n".collect($choices)->map(fn ($c) => '• '.$c[0])->implode("\n"),
        ];
    }
}
