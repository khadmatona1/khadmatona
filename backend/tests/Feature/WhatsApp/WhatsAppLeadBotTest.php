<?php

use App\Models\User;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Application\LeadBot\LeadBot;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Enums\MessageStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeWhatsAppGateway;

beforeEach(function () {
    Role::findOrCreate('Admin');
    config([
        'services.whatsapp.phone_number_id' => '111222333',
        'services.whatsapp.lead_bot.enabled' => true,
        'services.whatsapp.lead_bot.free_monthly_limit' => 900,
        'services.whatsapp.lead_bot.followup_template' => null,
    ]);
    // 11:00 in Marrakech: outside quiet hours.
    $this->travelTo('2026-12-14 10:00:00');

    $this->fake = new FakeWhatsAppGateway;
    $this->app->instance(WhatsAppGateway::class, $this->fake);
    User::factory()->create()->assignRole('Admin');

    $this->seq = 0;
    /** Delivers one customer message (text, tapped button/row, audio...) through the real webhook processor. */
    $this->receive = function (array $message, string $from = '212612345678', ?array $referral = null) {
        $raw = $message + ['from' => $from, 'id' => 'wamid.IN'.++$this->seq, 'timestamp' => (string) now()->timestamp];
        if ($referral) {
            $raw['referral'] = $referral;
        }
        app(InboundWebhookProcessor::class)->process(['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '111222333'],
            'contacts' => [['profile' => ['name' => 'Yasmine'], 'wa_id' => $from]],
            'messages' => [$raw],
        ]]]]]]);
    };
    $this->text = fn (string $body, ...$rest) => ($this->receive)(['type' => 'text', 'text' => ['body' => $body]], ...$rest);
    $this->tap = fn (string $id, string $title = 'x') => ($this->receive)(['type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => $id, 'title' => $title]]]);
    $this->conversation = fn () => Conversation::where('wa_id', '212612345678')->first();
    $this->lastInteractive = fn () => end($this->fake->interactives)['interactive'];
});

test('a new customer is asked buy/rent/sell, type, area, budget and name; the answers land on the conversation', function () {
    ($this->text)('السلام، شفت الموقع ديالكم وبغيت معلومات على العقار (REF: SITE)');

    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('intent')
        ->and($c->lead_source)->toBe('site')
        ->and($c->free_window_until)->toBeNull()
        ->and(($this->lastInteractive)()['type'])->toBe('button')
        ->and(collect(($this->lastInteractive)()['action']['buttons'])->pluck('reply.id')->all())->toBe(['buy', 'rent', 'sell']);

    // The bot's message is stored in the thread, readable, as an automated reply.
    $botMessage = Message::where('conversation_id', $c->id)->where('direction', MessageDirection::Outbound->value)->first();
    expect($botMessage->sender_type)->toBe(MessageSenderType::Ai)
        ->and($botMessage->type)->toBe('interactive')
        ->and($botMessage->body)->toContain('• 🏠 نشري');

    ($this->tap)('buy');
    expect(($this->conversation)()->bot_step)->toBe('type')->and(($this->lastInteractive)()['type'])->toBe('list');

    ($this->tap)('apartment');
    ($this->tap)('gueliz');
    expect(($this->conversation)()->bot_step)->toBe('budget')
        ->and(($this->lastInteractive)()['action']['sections'][0]['rows'][0]['description'])->toBe('أقل من 500.000 درهم');

    ($this->tap)('b2');
    expect(($this->conversation)()->bot_step)->toBe('name');

    ($this->text)('Ahmed');

    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('done')
        ->and($c->bot_answers)->toMatchArray(['intent' => 'buy', 'type' => 'apartment', 'zone' => 'gueliz', 'budget' => 'b2', 'name' => 'Ahmed'])
        ->and($c->tags)->toBe(['Achat', 'Appartement', 'Guéliz', 'Budget < 1 M', 'Site'])
        ->and(end($this->fake->texts)['body'])->toContain('شكرا Ahmed');

    $note = ConversationNote::where('conversation_id', $c->id)->sole();
    expect($note->body)->toContain('الطلب: 🏠 نشري')->toContain('الحي: جليز')->toContain('السمية / التيليفون: Ahmed')->toContain('المصدر: الموقع');

    // Done: further messages are for the commercial.
    $sent = count($this->fake->texts) + count($this->fake->interactives);
    ($this->text)('واش كاين شي حاجة فجليز؟');
    expect(count($this->fake->texts) + count($this->fake->interactives))->toBe($sent);
});

test('a Meta ad lead gets a free window, typed answers are understood, sellers skip the budget, other areas are typed', function () {
    ($this->text)('Bonjour ! Puis-je en savoir plus à ce sujet ?', '212612345678', ['source_type' => 'ad', 'source_id' => '123', 'ctwa_clid' => 'abc']);

    $c = ($this->conversation)();
    expect($c->lead_source)->toBe('meta')
        ->and($c->free_window_until->toDateTimeString())->toBe('2026-12-17 10:00:00');

    ($this->text)('نبيع');
    ($this->text)('عندي فيلا');
    ($this->tap)('other');
    expect(($this->conversation)()->bot_step)->toBe('zone_text');
    ($this->text)('Sidi Ghanem');
    expect(($this->conversation)()->bot_step)->toBe('name');
    ($this->text)('Karim');

    expect(($this->conversation)()->bot_answers)->toMatchArray(['intent' => 'sell', 'type' => 'villa', 'zone' => 'Sidi Ghanem', 'name' => 'Karim'])
        ->and(($this->conversation)()->tags)->toContain('Vente', 'Villa', 'Meta Ads');
});

test('"للبيع" is not mistaken for selling, and a second answer it cannot understand hands over to a human', function () {
    ($this->text)('slm');
    ($this->text)('عندك شقة للبيع؟');

    expect(($this->conversation)()->bot_step)->toBe('intent')
        ->and(($this->lastInteractive)()['action']['buttons'])->toHaveCount(3)
        ->and(($this->lastInteractive)()['body']['text'])->toStartWith('عافاك ختار');

    ($this->text)('واش كاين شي حاجة زوينة؟');
    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('handoff');
});

test('a voice note, or a commercial answering, makes the bot step aside', function () {
    ($this->text)('salam');
    ($this->receive)(['type' => 'audio', 'audio' => ['id' => 'MEDIA1', 'mime_type' => 'audio/ogg']]);
    expect(($this->conversation)()->bot_step)->toBe('handoff');

    // Another customer: the commercial replies from the phone while the bot waits.
    ($this->text)('salam', '212699999999');
    $other = Conversation::where('wa_id', '212699999999')->first();
    Message::create(['conversation_id' => $other->id, 'direction' => MessageDirection::Outbound, 'sender_type' => MessageSenderType::Agent,
        'type' => 'text', 'body' => 'Bonjour', 'status' => MessageStatus::Sent, 'occurred_at' => now(), 'wa_message_id' => 'wamid.ECHO1']);
    $before = count($this->fake->interactives);
    ($this->receive)(['type' => 'interactive', 'interactive' => ['button_reply' => ['id' => 'buy', 'title' => 'x']]], '212699999999');
    expect($other->fresh()->bot_step)->toBe('handoff')->and(count($this->fake->interactives))->toBe($before);
});

test('two first messages arriving together (even "unsupported" ones) get one welcome, not silence', function () {
    // Both sent in the same second; the webhooks reach us a moment later, one after the other.
    $sentAt = (string) now()->subSeconds(2)->timestamp;
    ($this->receive)(['type' => 'unsupported', 'timestamp' => $sentAt]);
    ($this->receive)(['type' => 'unsupported', 'timestamp' => $sentAt]);

    expect(($this->conversation)()->bot_step)->toBe('intent')
        ->and($this->fake->interactives)->toHaveCount(1);
});

test('the bot never jumps into an existing conversation and does nothing when switched off', function () {
    $existing = Conversation::factory()->create(['wa_id' => '212612345678', 'business_phone_number_id' => '111222333']);
    Message::create(['conversation_id' => $existing->id, 'direction' => MessageDirection::Inbound, 'sender_type' => MessageSenderType::Customer,
        'type' => 'text', 'body' => 'old', 'status' => MessageStatus::Received, 'occurred_at' => now()->subDay(), 'wa_message_id' => 'wamid.OLD']);

    ($this->text)('salam again');
    expect($existing->fresh()->bot_step)->toBe('off')->and($this->fake->interactives)->toBe([]);

    config(['services.whatsapp.lead_bot.enabled' => false]);
    ($this->text)('salam', '212600000001');
    expect(Conversation::where('wa_id', '212600000001')->first()->bot_step)->toBeNull()->and($this->fake->interactives)->toBe([]);
});

test('outside a Meta free window the bot stops before the monthly free tier runs out', function () {
    config(['services.whatsapp.lead_bot.free_monthly_limit' => 10]);

    ($this->text)('salam (REF: GG)');                       // 1 message used
    expect(($this->conversation)()->bot_step)->toBe('intent');

    // A full run may need 10 messages (questions, listings, thanks, PDF): with 1 used, a second Google/site lead can't start.
    ($this->text)('salam', '212600000002');
    expect(Conversation::where('wa_id', '212600000002')->first()->bot_step)->toBe('off')
        ->and(Conversation::where('wa_id', '212600000002')->first()->tags)->toBe(['Direct']);

    // A Meta ad lead is free, so it still gets the bot.
    ($this->text)('Bonjour', '212600000003', ['source_type' => 'ad', 'ctwa_clid' => 'z']);
    expect(Conversation::where('wa_id', '212600000003')->first()->bot_step)->toBe('intent');
});

test('quiet customers get two free reminders, then a "Reporté" task for the commercial; never at night', function () {
    ($this->text)('salam (REF: GG)');
    ($this->tap)('rent');
    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('type');

    $this->travel(30)->minutes();
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect($c->fresh()->followup_stage)->toBe(0);

    $this->travel(40)->minutes(); // 1h10 after the last answer
    $before = count($this->fake->interactives);
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect($c->fresh()->followup_stage)->toBe(1)
        ->and($c->fresh()->crm_status)->toBe(CrmStatus::PasDeReponse1)
        ->and(count($this->fake->interactives))->toBe($before + 1)
        ->and(($this->lastInteractive)()['body']['text'])->toStartWith('مازال معانا؟');

    // 22h after the last answer = 08:00 in Marrakech: quiet hours, nothing sent.
    $this->travelTo('2026-12-15 07:00:00');
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect($c->fresh()->followup_stage)->toBe(1);

    // 09:30 local, still inside the 24h window: second reminder.
    $this->travelTo('2026-12-15 08:30:00');
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect($c->fresh()->followup_stage)->toBe(2)->and($c->fresh()->crm_status)->toBe(CrmStatus::PasDeReponse2);

    // Day 2, no template (not a Meta lead anyway): task for the commercial, bot hands off.
    $this->travelTo('2026-12-16 09:00:00');
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    $c = $c->fresh();
    expect($c->crm_status)->toBe(CrmStatus::Reporte)
        ->and($c->callback_note)->toContain('من التيليفون')
        ->and($c->remind_at)->not->toBeNull()
        ->and($c->bot_step)->toBe('handoff')
        ->and($this->fake->templates)->toBe([]);
});

test('a customer who answers after a reminder resumes where they stopped', function () {
    ($this->text)('salam');
    $this->travel(70)->minutes();
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect(($this->conversation)()->crm_status)->toBe(CrmStatus::PasDeReponse1);

    ($this->tap)('buy');
    $c = ($this->conversation)();
    expect($c->crm_status)->toBe(CrmStatus::Nouveau)->and($c->followup_stage)->toBe(0)->and($c->bot_step)->toBe('type');
});

test('Meta ad leads get the follow-up template on day 2 only inside their free window', function () {
    config(['services.whatsapp.lead_bot.followup_template' => 'relance_offres']);
    ($this->text)('Bonjour', '212612345678', ['source_type' => 'ad', 'ctwa_clid' => 'abc']);
    $c = ($this->conversation)();
    $c->forceFill(['followup_stage' => 2])->save();

    $this->travelTo('2026-12-16 09:00:00'); // 47h later, window open until 17/12 10:00
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect($this->fake->templates)->toHaveCount(1)
        ->and($this->fake->templates[0]['name'])->toBe('relance_offres')
        ->and($c->fresh()->followup_stage)->toBe(3);

    $this->travelTo('2026-12-18 11:00:00'); // 97h: task for the commercial, no paid message
    $this->artisan('whatsapp:lead-followups')->assertSuccessful();
    expect($c->fresh()->crm_status)->toBe(CrmStatus::Reporte)->and($this->fake->templates)->toHaveCount(1);
});

test('asking the price mid-way: the bot takes name + phone, and at night promises a call in the morning', function () {
    $this->travelTo('2026-12-14 20:30:00'); // 21:30 in Marrakech
    ($this->text)('salam');
    ($this->text)('بشحال الشقة؟');

    expect(($this->conversation)()->bot_step)->toBe('name')
        ->and(end($this->fake->texts)['body'])->toContain('خلي لينا سميتك ونمرة التيليفون');

    ($this->text)('Karim 0612345678');
    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('done')
        ->and($c->bot_answers['name'])->toBe('Karim 0612345678')
        ->and(end($this->fake->texts)['body'])->toStartWith('شكرا Karim 🙏')->toContain('غدا فالصباح');
});

test('a commercial\'s OLD messages do not stop a bot started later; only new ones do', function () {
    $c = Conversation::factory()->create(['wa_id' => '212612345678', 'business_phone_number_id' => '111222333', 'last_inbound_at' => now()]);
    Message::create(['conversation_id' => $c->id, 'direction' => MessageDirection::Outbound, 'sender_type' => MessageSenderType::Agent,
        'type' => 'text', 'body' => 'old reply', 'status' => MessageStatus::Sent, 'occurred_at' => now()->subDay(), 'wa_message_id' => 'wamid.OLDAGENT']);
    $c->forceFill(['bot_answers' => [], 'lead_source' => 'site'])->save();
    app(LeadBot::class)->ask($c->fresh(), 'intent');

    $this->travel(5)->seconds();
    ($this->tap)('rent');
    expect($c->fresh()->bot_step)->toBe('type');
});

test('in "evening" mode the bot only greets new customers outside office hours', function () {
    config(['services.whatsapp.lead_bot.hours' => 'evening']);

    ($this->text)('salam'); // 11:00 local: the team answers
    expect(($this->conversation)()->bot_step)->toBeNull()->and($this->fake->interactives)->toBe([]);

    $this->travelTo('2026-12-14 19:00:00'); // 20:00 local
    ($this->text)('salam', '212600000009');
    expect(Conversation::where('wa_id', '212600000009')->first()->bot_step)->toBe('intent');
});

test('typed budgets are understood the Moroccan way: buy = budget to budget + 10 مليون, rent per night ±20%', function () {
    $bot = app(LeadBot::class);

    expect($bot->parseBudget('50 مليون', 'buy'))->toMatchArray(['min' => 500_000, 'max' => 600_000])
        ->and($bot->parseBudget('٥٠ مليون', 'buy'))->toMatchArray(['min' => 500_000, 'max' => 600_000])
        ->and($bot->parseBudget('1.2 مليار', 'buy'))->toMatchArray(['min' => 12_000_000, 'max' => 12_100_000])
        ->and($bot->parseBudget('800.000 درهم', 'buy'))->toMatchArray(['min' => 800_000, 'max' => 900_000])
        ->and($bot->parseBudget('2 million dh', 'buy'))->toMatchArray(['min' => 2_000_000])
        ->and($bot->parseBudget('700 درهم الليلة', 'rent'))->toMatchArray(['period' => 'night', 'min' => 560, 'max' => 840])
        ->and($bot->parseBudget('6000 للشهر', 'rent'))->toMatchArray(['period' => 'month', 'min' => 4800, 'max' => 7200])
        ->and($bot->parseBudget('ما عرفتش', 'buy'))->toBeNull();
});

test('after the budget the bot sends matching listings from the site, with their links', function () {
    config(['app.frontend_url' => 'https://khadmatona.com']);
    $make = fn (array $attrs) => Property::factory()->create($attrs + [
        'type' => 'appartement', 'status' => 'disponible', 'approval_status' => 'approved',
    ]);
    $hit = $make(['title' => 'Appart Hivernage', 'transaction_type' => 'rent', 'price_period' => 'night', 'price' => 700_00]);
    $make(['title' => 'Trop cher', 'transaction_type' => 'rent', 'price_period' => 'night', 'price' => 2_000_00]);
    $make(['title' => 'Au mois', 'transaction_type' => 'rent', 'price_period' => 'month', 'price' => 700_00]);
    $make(['title' => 'En attente', 'transaction_type' => 'rent', 'price_period' => 'night', 'price' => 700_00, 'approval_status' => 'pending_approval']);
    $make(['title' => 'A vendre', 'transaction_type' => 'sale', 'price' => 700_00]);

    ($this->text)('salam');
    ($this->tap)('rent');
    ($this->tap)('apartment');
    ($this->tap)('hivernage');
    ($this->text)('700 درهم لليلة');

    $c = ($this->conversation)();
    $listings = collect($this->fake->texts)->pluck('body')->first(fn ($b) => str_contains($b, '/properties/'));
    expect($c->bot_step)->toBe('name')
        ->and($listings)->toContain('Appart Hivernage')->toContain('https://khadmatona.com/properties/'.$hit->id)->toContain('700 درهم / الليلة')
        ->not->toContain('Trop cher')->not->toContain('Au mois')->not->toContain('En attente')->not->toContain('A vendre')
        ->and($c->bot_answers['_proposed'])->toBe([$hit->id]);

    // Buying with "50 مليون": only 50–60 مليون listings.
    $make(['title' => 'Appart 55M', 'transaction_type' => 'sale', 'price' => 550_000_00]);
    $make(['title' => 'Appart 70M', 'transaction_type' => 'sale', 'price' => 700_000_00]);
    $wa = '212600000077';
    $tap = fn (string $id) => ($this->receive)(['type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => $id, 'title' => 'x']]], $wa);
    ($this->text)('salam', $wa);
    $tap('buy');
    $tap('apartment');
    $tap('gueliz');
    ($this->text)('50 مليون', $wa);
    $buy = collect($this->fake->texts)->pluck('body')->last(fn ($b) => str_contains($b, '/properties/'));
    expect($buy)->toContain('Appart 55M')->toContain('550.000 درهم')->not->toContain('Appart 70M');
});
