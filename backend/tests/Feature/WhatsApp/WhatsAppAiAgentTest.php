<?php

use App\Models\User;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\WhatsApp\Application\Agent\AiAgent;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Models\AiUsage;
use App\Modules\WhatsApp\Domain\Models\BotSettings;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Infrastructure\ElevenLabsSpeechToText;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeAgentBrain;
use Tests\Support\FakeSpeechToText;
use Tests\Support\FakeWhatsAppGateway;

beforeEach(function () {
    Role::findOrCreate('Admin');
    config([
        'app.frontend_url' => 'https://khadmatona.com',
        'services.whatsapp.phone_number_id' => '111222333',
        'services.whatsapp.lead_bot.enabled' => true,
        'services.whatsapp.lead_bot.hours' => 'always',
        'services.whatsapp.lead_bot.free_monthly_limit' => 900,
        'services.whatsapp.lead_bot.followup_template' => null,
        'services.whatsapp.ai_agent.debounce_seconds' => 0,
    ]);
    $this->travelTo('2026-12-14 10:00:00'); // 11:00 in Marrakech

    $this->fake = new FakeWhatsAppGateway;
    $this->app->instance(WhatsAppGateway::class, $this->fake);
    $this->brain = new FakeAgentBrain;
    $this->app->instance(AgentBrain::class, $this->brain);
    $this->speech = new FakeSpeechToText;
    $this->app->instance(SpeechToText::class, $this->speech);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');

    BotSettings::editable()->fill(['ai_enabled' => true, 'ai_cap_mad' => 200, 'ai_scope' => 'meta', 'ai_instructions' => 'المكتب فجليز، عمارة 6.'])->save();

    $this->seq = 0;
    $this->receive = function (array $message, string $from = '212612345678', bool $ad = true) {
        $raw = $message + ['from' => $from, 'id' => 'wamid.IN'.++$this->seq, 'timestamp' => (string) now()->timestamp];
        if ($ad && $this->seq === 1) {
            $raw['referral'] = ['source_type' => 'ad', 'ctwa_clid' => 'abc'];
        }
        app(InboundWebhookProcessor::class)->process(['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '111222333'],
            'contacts' => [['profile' => ['name' => 'Yasmine'], 'wa_id' => $from]],
            'messages' => [$raw],
        ]]]]]]);
        $this->travel(10)->seconds();
    };
    $this->text = fn (string $body, ...$rest) => ($this->receive)(['type' => 'text', 'text' => ['body' => $body]], ...$rest);
    $this->conversation = fn () => Conversation::where('wa_id', '212612345678')->first();
});

test('a Meta ad lead is answered by the AI agent like a person, not by the button bot', function () {
    $this->brain->then('السلام عليكم ومرحبا بيك 😊 واش باغي تشري ولا تكري؟');

    ($this->text)('Bonjour ! Puis-je en savoir plus à ce sujet ?');

    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('ai')
        ->and($c->ai_enabled)->toBeTrue()
        ->and($this->fake->interactives)->toBe([])
        ->and(end($this->fake->texts)['body'])->toBe('السلام عليكم ومرحبا بيك 😊 واش باغي تشري ولا تكري؟')
        ->and(Message::where('conversation_id', $c->id)->where('direction', 'outbound')->first()->sender_type)->toBe(MessageSenderType::Ai)
        ->and($this->brain->calls[0]['model'])->toBe('claude-opus-5-5')
        ->and($this->brain->calls[0]['system'])->toContain('Khadmatona')->toContain('المكتب فجليز، عمارة 6.')
        ->and($this->brain->lastUserText())->toContain('Puis-je en savoir plus')->toContain('Yasmine')
        ->and(collect($this->brain->calls[0]['tools'])->pluck('name')->all())->toBe(['search_listings', 'send_listing_photos', 'save_customer_details', 'book_appointment', 'hand_off'])
        ->and(AiUsage::where('kind', 'llm')->count())->toBe(1);

    // The conversation goes on with the agent.
    $this->brain->then('مزيان! شحال الميزانية ديالك؟');
    ($this->text)('بغيت نكري');
    expect(end($this->fake->texts)['body'])->toBe('مزيان! شحال الميزانية ديالك؟')
        ->and($this->brain->calls[1]['messages'])->toHaveCount(3); // user, assistant, user
});

test('it searches real listings, sends a property, saves the name and books a visit', function () {
    $hit = Property::factory()->create(['title' => 'Appart Guéliz 2ch', 'type' => 'appartement', 'status' => 'disponible',
        'approval_status' => 'approved', 'transaction_type' => 'rent', 'price_period' => 'night', 'price' => 700_00]);
    Property::factory()->create(['title' => 'Pas publié', 'type' => 'appartement', 'status' => 'disponible',
        'approval_status' => 'pending_approval', 'transaction_type' => 'rent', 'price_period' => 'night', 'price' => 700_00]);

    $this->brain
        ->then('', [['name' => 'search_listings', 'input' => ['transaction' => 'rent', 'type' => 'appartement', 'period' => 'night', 'min_dh' => 560, 'max_dh' => 840]]])
        ->then('عندنا هادي ب700 درهم لليلة 👉 https://khadmatona.com/properties/'.$hit->id);
    ($this->text)('بغيت نكري بارتما ب 700 درهم لليلة');

    expect($this->brain->lastToolResults()[0])->toContain('Appart Guéliz 2ch')->toContain('"price_dh":700')->not->toContain('Pas publié')
        ->and(end($this->fake->texts)['body'])->toContain('/properties/'.$hit->id);

    $this->brain
        ->then('', [['name' => 'send_listing_photos', 'input' => ['property_id' => $hit->id]], ['name' => 'save_customer_details', 'input' => ['name' => 'Karim', 'intent' => 'rent']]])
        ->then('واش بغيتي تجي تشوفها؟');
    ($this->text)('صيفط ليا التصاور، أنا كريم');

    $c = ($this->conversation)();
    expect(collect($this->fake->texts)->pluck('body')->implode("\n"))->toContain('Appart Guéliz 2ch')
        ->and($c->property_id)->toBe($hit->id)
        ->and($c->bot_answers['name'])->toBe('Karim');

    $this->brain
        ->then('', [['name' => 'book_appointment', 'input' => ['kind' => 'visit', 'datetime' => '2026-12-15 17:00', 'name' => 'Karim', 'property_id' => $hit->id]]])
        ->then('صافي، الموعد غدا مع 5 د العشية 👍');
    ($this->text)('غدا مع 5');

    $c = ($this->conversation)();
    expect($c->crm_status)->toBe(CrmStatus::Reporte)
        ->and($c->callback_at->toIso8601String())->toBe('2026-12-15T16:00:00+00:00')
        ->and($c->remind_at->toIso8601String())->toBe('2026-12-15T15:00:00+00:00')
        ->and($c->callback_note)->toContain('زيارة')->toContain('#'.$hit->id)
        ->and(ConversationNote::where('conversation_id', $c->id)->latest('id')->first()->body)->toContain('موعد من الإيجنت')
        ->and(end($this->fake->texts)['body'])->toBe('صافي، الموعد غدا مع 5 د العشية 👍');
});

test('voice notes are transcribed and photos are shown to the model', function () {
    $this->brain->then('شفت الأوديو ديالك 👌');
    $this->fake->media = ['content' => 'OGGDATA', 'mime' => 'audio/ogg'];
    ($this->receive)(['type' => 'audio', 'audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]]);

    $voice = Message::where('type', 'audio')->sole();
    expect($voice->payload['transcript'])->toBe('بغيت نكري شي بارتما فجليز')
        ->and($this->brain->lastUserText())->toContain('[🎤] بغيت نكري شي بارتما فجليز')
        ->and(AiUsage::where('kind', 'stt')->sole()->seconds)->toBe(12);

    $this->brain->then('زوينة!');
    $this->fake->media = ['content' => 'JPEGDATA', 'mime' => 'image/jpeg'];
    ($this->receive)(['type' => 'image', 'image' => ['id' => 'media-2', 'mime_type' => 'image/jpeg', 'caption' => 'بحال هادي']]);

    $messages = end($this->brain->calls)['messages'];
    $image = collect(end($messages)['content'])->firstWhere('type', 'image');
    expect($image['source'])->toBe(['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode('JPEGDATA')]);
});

test('a voice note it cannot transcribe is handled kindly', function () {
    $this->speech->text = null;
    $this->brain->then('سمحلي ما قدرتش نسمع الأوديو، تقدر تكتب ليا؟');
    ($this->receive)(['type' => 'audio', 'audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg', 'voice' => true]]);

    expect(Message::where('type', 'audio')->sole()->payload['transcript_failed'])->toBeTrue()
        ->and($this->brain->lastUserText())->toContain('could not be transcribed')
        ->and(AiUsage::where('kind', 'stt')->count())->toBe(0);
});

test('the monthly cap: over it, new leads get the free button bot and a running chat goes to the team', function () {
    $this->brain->then('مرحبا');
    ($this->text)('salam');
    expect(($this->conversation)()->bot_step)->toBe('ai');

    // 200 MAD = 20 USD spent this month.
    AiUsage::create(['kind' => 'llm', 'model' => 'claude-opus-5-5', 'cost_micro_usd' => 20_000_000]);

    ($this->text)('واش كاين شي حاجة؟');
    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('handoff')
        ->and($c->ai_enabled)->toBeFalse()
        ->and(ConversationNote::where('conversation_id', $c->id)->latest('id')->first()->body)->toContain('السقف')
        ->and($this->brain->calls)->toHaveCount(1);

    ($this->text)('salam', '212600000002');
    expect(Conversation::where('wa_id', '212600000002')->first()->bot_step)->toBe('intent')
        ->and($this->fake->interactives)->not->toBe([]);
});

test('only Meta ad leads by default; "all" also covers Google and site leads', function () {
    ($this->text)('salam (REF: GG)', '212600000001', false);
    expect(Conversation::where('wa_id', '212600000001')->first()->bot_step)->toBe('intent')->and($this->brain->calls)->toBe([]);

    BotSettings::editable()->fill(['ai_scope' => 'all'])->save();
    $this->brain->then('مرحبا بيك');
    ($this->text)('salam (REF: SITE)', '212600000002', false);
    expect(Conversation::where('wa_id', '212600000002')->first()->bot_step)->toBe('ai');
});

test('without a Claude key, or switched off, the free bot answers', function () {
    $this->brain->configured = false;
    ($this->text)('salam');
    expect(($this->conversation)()->bot_step)->toBe('intent')->and($this->brain->calls)->toBe([]);
});

test('a commercial writing stops the agent; hand_off stops it after a last message', function () {
    $this->brain->then('مرحبا');
    ($this->text)('salam');
    $c = ($this->conversation)();
    app(WhatsAppMessenger::class)->sendText($c, 'Bonjour, Loubna de Khadmatona', MessageSenderType::Agent, $this->admin);

    ($this->text)('اوكي');
    expect(($this->conversation)()->bot_step)->toBe('handoff')->and($this->brain->calls)->toHaveCount(1);

    // Another lead asks for a person.
    BotSettings::editable()->fill(['ai_scope' => 'all'])->save();
    $this->brain
        ->then('', [['name' => 'hand_off', 'input' => ['reason' => 'بغا يهضر مع شي واحد']]])
        ->then('واخا، غادي يتاصل بيك واحد من الفريق دابا 🙏');
    ($this->text)('salam', '212600000005');
    $other = Conversation::where('wa_id', '212600000005')->first();
    expect($other->bot_step)->toBe('handoff')
        ->and(end($this->fake->texts)['body'])->toBe('واخا، غادي يتاصل بيك واحد من الفريق دابا 🙏')
        ->and(ConversationNote::where('conversation_id', $other->id)->sole()->body)->toContain('بغا يهضر مع شي واحد');

    $calls = count($this->brain->calls);
    ($this->text)('allo?', '212600000005');
    expect($this->brain->calls)->toHaveCount($calls);
});

test('the owner sets up the agent on the bot page and sees the month\'s spend', function () {
    AiUsage::create(['kind' => 'llm', 'model' => 'claude-opus-5-5', 'cost_micro_usd' => 3_500_000]);

    $res = $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', [
        'ai_enabled' => true, 'ai_model' => 'claude-haiku-5-5', 'ai_cap_mad' => 150, 'ai_scope' => 'all', 'ai_instructions' => 'الكرا غير من 3 ليالي.',
    ])->assertOk();

    expect($res->json('data.ai'))->toMatchArray([
        'enabled' => true, 'configured' => true, 'voice_configured' => true, 'model' => 'claude-haiku-5-5',
        'cap_mad' => 150, 'spent_mad' => 35, 'scope' => 'all', 'instructions' => 'الكرا غير من 3 ليالي.',
    ]);

    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['ai_model' => 'gpt-5'])->assertUnprocessable();

    $this->brain->then('مرحبا');
    ($this->text)('salam (REF: SITE)', '212600000003', false);
    expect($this->brain->calls[0]['model'])->toBe('claude-haiku-5-5')->and($this->brain->calls[0]['system'])->toContain('الكرا غير من 3 ليالي.');
});

test('ElevenLabs transcription: sends the voice note, reads the text and its length', function () {
    config(['services.elevenlabs.api_key' => 'xi-test']);
    Http::fake(['api.elevenlabs.io/*' => Http::response([
        'text' => 'بغيت نشري فجليز ب 80 مليون', 'words' => [['text' => 'بغيت', 'start' => 0.1, 'end' => 0.6], ['text' => 'مليون', 'start' => 6.2, 'end' => 7.4]],
    ])]);

    $result = app(ElevenLabsSpeechToText::class)->transcribe('OGG', 'audio/ogg; codecs=opus');

    expect($result)->toBe(['text' => 'بغيت نشري فجليز ب 80 مليون', 'seconds' => 8]);
    Http::assertSent(fn ($request) => $request->url() === 'https://api.elevenlabs.io/v1/speech-to-text'
        && $request->hasHeader('xi-api-key', 'xi-test')
        && collect($request->data())->contains(fn ($part) => ($part['name'] ?? null) === 'model_id' && $part['contents'] === 'scribe_v3'));
});

test('started by hand on an old chat, old staff messages do not stop the agent', function () {
    BotSettings::editable()->fill(['ai_enabled' => false])->save();
    ($this->text)('salam', '212600000009', false);
    $c = Conversation::where('wa_id', '212600000009')->first();
    app(WhatsAppMessenger::class)->sendText($c, 'Bonjour, Loubna de Khadmatona', MessageSenderType::Agent, $this->admin);
    $this->travel(1)->minutes();
    $c->forceFill(['bot_step' => 'off'])->save();

    BotSettings::editable()->fill(['ai_enabled' => true, 'ai_scope' => 'all'])->save();
    ($this->text)('بغيت شقة فجليز', '212600000009', false);
    $c->refresh();
    $this->brain->then('مرحبا بيك! شحال الميزانية ديالك؟');
    app(AiAgent::class)->start($c, $c->messages()->latest('id')->first());

    expect($c->fresh()->bot_step)->toBe('ai')
        ->and($this->brain->calls)->toHaveCount(1)
        ->and(end($this->fake->texts)['body'])->toBe('مرحبا بيك! شحال الميزانية ديالك؟');
});
