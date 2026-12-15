<?php

namespace App\Modules\WhatsApp\Application\LeadBot;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Modules\WhatsApp\Application\Agent\AiAgent;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\BotSettings;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Domain\Support\LeadSource;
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
    private const RUN_BUDGET = 10;

    public function __construct(
        private readonly WhatsAppMessenger $messenger,
        private readonly FreeMessageAllowance $allowance,
        private readonly LeadBotTexts $texts,
        private readonly PropertyDirectory $properties,
        private readonly AiAgent $agent,
    ) {}

    /** On/off: the dashboard switch when set, else WHATSAPP_LEAD_BOT_ENABLED. */
    public static function enabled(): bool
    {
        return BotSettings::current()->enabled ?? (bool) config('services.whatsapp.lead_bot.enabled', false);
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
                $this->coverIfUnanswered($conversation->fresh(), $inbound);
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

        // The AI agent is talking with this customer.
        if ($conversation->bot_step === 'ai') {
            $this->agent->queue($inbound);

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

    /**
     * Neither the button bot nor the AI agent is talking with this customer
     * (old chat, bot finished or handed off, team hours): the AI agent
     * answers if nobody does within a few minutes.
     */
    private function coverIfUnanswered(?Conversation $conversation, Message $inbound): void
    {
        if ($conversation !== null && in_array($conversation->bot_step, [null, 'off', 'done', 'handoff'], true)) {
            $this->agent->scheduleTakeover($inbound);
        }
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

        // The paid AI agent answers instead, when on and under its monthly cap.
        if ($this->agent->takesOver($conversation)) {
            $this->agent->start($conversation, $inbound);

            return;
        }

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
            'budget' => $this->pick($this->budgets($answers), $replyId, $text) ?? ($text !== '' ? 'text:'.Str::limit($text, 60, '') : null),
            'zone_text' => $text !== '' ? Str::limit($text, 60, '') : null,
            'name' => $text !== '' ? Str::limit($text, 80, '') : null,
            default => null,
        };

        // "Bchhal?" mid-way: the team gives prices; take the contact now.
        if ($value === null && $step !== 'name' && $this->asksPrice($text)) {
            unset($answers['_retry']);
            $conversation->fill(['bot_answers' => $answers])->save();
            if ($this->send($conversation, $this->texts->get('price_asked'), null)) {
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
            $this->ask($conversation, $step, $this->texts->get('retry'));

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

        if ($step === 'budget') {
            $this->proposeListings($conversation);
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
            'intent' => $this->buttons($prefix === '' ? $this->texts->get('welcome') : $prefix.$this->texts->get('ask_intent'), LeadBotScript::INTENTS),
            'type' => $this->list($prefix.$this->texts->get($intent === 'sell' ? 'ask_type_sell' : 'ask_type'), LeadBotScript::TYPES),
            'zone' => $this->list($prefix.$this->texts->get($intent === 'sell' ? 'ask_zone_sell' : 'ask_zone'), LeadBotScript::ZONES),
            'budget' => $this->list($prefix.$this->texts->get($intent === 'rent' ? 'ask_budget_rent' : 'ask_budget_buy'), $this->budgets($answers)),
            'zone_text' => [null, $prefix.$this->texts->get('ask_zone_text')],
            default => [null, $prefix.$this->texts->get('ask_name')],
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
        $thanks = $this->texts->get(self::outsideOfficeHours() ? 'done_evening' : 'done', $name !== '' ? $name : null);

        $this->send($conversation, $thanks, null);
        $this->sendPdf($conversation);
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
        if (! empty($a['_proposed'])) {
            $body .= "\nعقارات تصيفطو ليه: ".implode(', ', array_map(fn ($id) => '#'.$id, $a['_proposed']));
        }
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
        $hours = BotSettings::current()->hours ?? config('services.whatsapp.lead_bot.hours', 'always');

        return $hours !== 'evening' || self::outsideOfficeHours();
    }

    private function detectSource(string $body, bool $referral): string
    {
        return LeadSource::detect($body, $referral ? ['ad' => true] : null);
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

    /** Up to 3 published listings matching the answers, in one message with their links (skipped when none). */
    private function proposeListings(Conversation $conversation): void
    {
        $a = $conversation->bot_answers ?? [];
        $intent = $a['intent'] ?? null;
        if (! in_array($intent, ['buy', 'rent'], true) || ! $this->allowance->allows($conversation)) {
            return;
        }

        $range = $this->budgetRange($a);
        $zone = $a['zone'] ?? null;
        $district = $zone === null ? null : (str_starts_with($zone, 'text:') ? substr($zone, 5) : (LeadBotScript::ZONES[$zone][1] ?? null));

        try {
            $listings = $this->properties->matchListings([
                'transaction' => $intent === 'rent' ? 'rent' : 'sale',
                'period' => $range['period'] ?? null,
                'types' => LeadBotScript::SITE_TYPES[$a['type'] ?? ''] ?? [],
                'min_cents' => isset($range['min']) ? $range['min'] * 100 : null,
                'max_cents' => isset($range['max']) ? $range['max'] * 100 : null,
                'target_cents' => isset($range['target']) ? $range['target'] * 100 : null,
                'district' => $district,
            ]);
        } catch (\Throwable $e) {
            Log::warning('whatsapp.lead_bot.match_failed', ['conversation_id' => $conversation->id, 'error' => $e->getMessage()]);

            return;
        }

        if ($listings === []) {
            return;
        }

        $blocks = array_map(fn (array $l) => $this->listingText($l), $listings);
        $body = trim($this->texts->get('matches_intro')."\n\n".implode("\n\n", $blocks)."\n\n".$this->texts->get('matches_outro'));
        if ($this->send($conversation, Str::limit($body, 4000, ''), null)) {
            $a['_proposed'] = array_column($listings, 'id');
            $conversation->forceFill(['bot_answers' => $a])->save();
        }
    }

    /** @param  array<string, mixed>  $l */
    private function listingText(array $l): string
    {
        $price = number_format(((int) $l['price_cents']) / 100, 0, ',', '.').' درهم';
        $price .= match ($l['price_period'] ?? null) {
            'night' => ' / الليلة',
            'month' => ' / الشهر',
            default => '',
        };
        $facts = array_filter([
            ($l['surface'] ?? 0) ? $l['surface'].' m²' : null,
            ($l['bedrooms'] ?? 0) ? $l['bedrooms'].' بيوت' : null,
        ]);

        return implode("\n", array_filter([
            '🏠 '.$l['title'],
            filled($l['district'] ?? null) ? '📍 '.$l['district'] : null,
            '💰 '.$price.($facts ? ' · '.implode(' · ', $facts) : ''),
            '👉 '.$l['url'],
        ]));
    }

    /**
     * The DH range to search with: a tapped choice's range, or a typed budget
     * (buy: budget to budget + 10 مليون; rent: ±20%).
     *
     * @return array{period?: ?string, min?: ?int, max?: ?int, target?: ?int}
     */
    private function budgetRange(array $answers): array
    {
        $budget = (string) ($answers['budget'] ?? '');
        if (isset(LeadBotScript::BUDGET_RANGES[$budget])) {
            [$period, $min, $max] = LeadBotScript::BUDGET_RANGES[$budget];

            return ['period' => $period, 'min' => $min, 'max' => $max];
        }

        return str_starts_with($budget, 'text:') ? ($this->parseBudget(substr($budget, 5), $answers['intent'] ?? 'buy') ?? []) : [];
    }

    /**
     * "50 مليون", "1.2 مليار", "800000", "700 درهم الليلة", "5000 فالشهر"...
     * Moroccan usage: مليون = 10,000 DH, مليار = 10,000,000 DH.
     *
     * @return array{period: ?string, min: int, max: int, target: int}|null
     */
    public function parseBudget(string $text, string $intent): ?array
    {
        $t = mb_strtolower(strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '،' => ',']));
        if (! preg_match('/\d+(?:[ .,]\d{3})*(?:[.,]\d+)?/u', $t, $m)) {
            return null;
        }
        $raw = $m[0];
        // "500 000" / "500.000" = thousands; "1.5" / "1,5" = decimal.
        $n = preg_match('/^\d{1,3}([ .,]\d{3})+$/', $raw) ? (float) preg_replace('/\D/', '', $raw) : (float) str_replace(',', '.', $raw);
        if ($n <= 0) {
            return null;
        }

        if ($intent === 'rent') {
            $night = preg_match('/ليل|nuit|night/u', $t) === 1 || (preg_match('/شهر|mois|month/u', $t) !== 1 && $n <= 2500);
            $dh = (int) round($n);

            return ['period' => $night ? 'night' : 'month', 'min' => (int) round($dh * 0.8), 'max' => (int) round($dh * 1.2), 'target' => $dh];
        }

        $dh = match (true) {
            preg_match('/مليار|milliard/u', $t) === 1 => $n * 10_000_000,
            preg_match('/(مليون|million).*(درهم|dh|mad)/u', $t) === 1 => $n * 1_000_000,
            preg_match('/مليون|million|\bm\b/u', $t) === 1 => $n * 10_000,
            $n >= 10_000 => $n,
            default => $n * 10_000, // "50" alone = 50 مليون
        };
        $dh = (int) round($dh);

        return ['period' => null, 'min' => $dh, 'max' => $dh + 100_000, 'target' => $dh + 50_000];
    }

    /** The owner's PDF (catalogue...) after the thank-you, if set and switched on. */
    private function sendPdf(Conversation $conversation): void
    {
        $settings = BotSettings::current();
        if (! $settings->hasPdf() || ! $settings->pdf_send || ! $this->allowance->allows($conversation)) {
            return;
        }

        try {
            $this->messenger->sendDocument(
                $conversation,
                (string) $settings->pdfUrl(),
                (string) $settings->pdf_name,
                filled($settings->pdf_caption) ? (string) $settings->pdf_caption : null,
                MessageSenderType::Ai,
            );
        } catch (WhatsAppNotConfiguredException|ConversationWindowClosedException|WhatsAppRequestFailedException $e) {
            Log::warning('whatsapp.lead_bot.pdf_failed', ['conversation_id' => $conversation->id, 'reason' => $e->getMessage()]);
        }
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
