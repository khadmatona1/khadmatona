<?php

use App\Models\User;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\WhatsApp\Application\Agent\AgentPrompt;
use App\Modules\WhatsApp\Application\Agent\AiAgent;
use App\Modules\WhatsApp\Application\Agent\SpokenDarija;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Application\Jobs\RunAiAgentReply;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use App\Modules\WhatsApp\Domain\Contracts\TextToSpeech;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Models\AiUsage;
use App\Modules\WhatsApp\Domain\Models\BotSettings;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Infrastructure\ElevenLabsSpeechToText;
use App\Modules\WhatsApp\Infrastructure\ElevenLabsTextToSpeech;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeAgentBrain;
use Tests\Support\FakeSpeechToText;
use Tests\Support\FakeTextToSpeech;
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
    $this->voice = new FakeTextToSpeech;
    $this->app->instance(TextToSpeech::class, $this->voice);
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

    $voice = Message::where('type', 'audio')->where('direction', 'inbound')->sole();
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

    expect(Message::where('type', 'audio')->where('direction', 'inbound')->sole()->payload['transcript_failed'])->toBeTrue()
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

test('a commercial writing stops the agent; hand_off alerts the team and the agent stays polite', function () {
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
    expect($other->bot_step)->toBe('ai')
        ->and(end($this->fake->texts)['body'])->toBe('واخا، غادي يتاصل بيك واحد من الفريق دابا 🙏')
        ->and(ConversationNote::where('conversation_id', $other->id)->sole()->body)->toContain('بغا يهضر مع شي واحد');

    // The customer is not left alone until the commercial writes.
    $this->brain->then('الفريق غادي يعيط ليك فهاد الدقائق إن شاء الله 🙏');
    ($this->text)('allo?', '212600000005');
    expect(end($this->fake->texts)['body'])->toBe('الفريق غادي يعيط ليك فهاد الدقائق إن شاء الله 🙏');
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
    // Nobody answers: the agent picks the chat up by itself.
    $this->brain->then('مرحبا بيك! شحال الميزانية ديالك؟');
    ($this->text)('بغيت شقة فجليز', '212600000009', false);

    expect($c->fresh()->bot_step)->toBe('ai')
        ->and($this->brain->calls)->toHaveCount(1)
        ->and(end($this->fake->texts)['body'])->toBe('مرحبا بيك! شحال الميزانية ديالك؟');
});

test('a voice note gets a voice note back; text, links and failures stay text', function () {
    BotSettings::editable()->fill(['ai_voice_id' => 'voiceGhalia01'])->save();
    $voice = fn () => ($this->receive)(['type' => 'audio', 'audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]]);

    $this->brain->then('مرحبا بيك 😊 شنو الميزانية ديالك؟');
    $voice();
    $c = ($this->conversation)();
    $reply = $c->messages()->latest('id')->first();
    expect($reply->type)->toBe('audio')
        ->and($reply->body)->toBe('مرحبا بيك 😊 شنو الميزانية ديالك؟')
        ->and($this->voice->spoken)->toBe([['text' => 'مرحبا بيك  شنو الميزانية ديالك؟', 'voice' => 'voiceGhalia01']])
        ->and($this->fake->voices)->toHaveCount(1)
        ->and(end($this->brain->calls)['messages'][0]['content'])->toContain(['type' => 'text', 'text' => '[The customer sent a voice note: your reply will be read aloud as a WhatsApp voice note. Write it to be spoken: Moroccan Darija in Arabic letters, one or two short natural sentences, no emojis, no lists, no links or long numbers.]']);

    // WhatsApp downloads the file from a public, unguessable link.
    $link = $this->fake->voices[0]['link'];
    expect($link)->toStartWith('https://khadmatona.com/api/v1/whatsapp/bot-file/')->toEndWith('/khadmatona.ogg');
    $this->get(str_replace('https://khadmatona.com', '', $link))->assertOk()->assertHeader('Content-Type', 'audio/ogg');
    $this->get('/api/v1/whatsapp/bot-file/'.str_repeat('a', 48).'/khadmatona.ogg')->assertNotFound();

    // Written message: written reply.
    $this->brain->then('عندنا شقة فجليز ب 6000 درهم');
    ($this->text)('بغيت للكرا');
    expect($c->messages()->latest('id')->first()->type)->toBe('text')->and($this->voice->spoken)->toHaveCount(1);

    // A reply with a link is sent as text.
    $this->brain->then('شوف هنا: https://khadmatona.com/properties/46');
    $voice();
    expect($c->messages()->latest('id')->first()->type)->toBe('text');

    // ElevenLabs down: text.
    $this->voice->fails = true;
    $this->brain->then('واخا، نعيطو ليك غدا');
    $voice();
    expect($c->messages()->latest('id')->first())->type->toBe('text')->body->toBe('واخا، نعيطو ليك غدا');

    // Switched off by the owner: text.
    $this->voice->fails = false;
    BotSettings::editable()->fill(['ai_voice_replies' => false])->save();
    $this->brain->then('مرحبا');
    $voice();
    expect($c->messages()->latest('id')->first()->type)->toBe('text');
});

test('ElevenLabs voice: asks for Ogg/Opus in the chosen voice, and lists the voices', function () {
    config(['services.elevenlabs.api_key' => 'xi-test', 'services.elevenlabs.voice_id' => null]);
    Http::fake([
        'api.elevenlabs.io/v1/text-to-speech/*' => Http::response('OggS...', 200, ['Content-Type' => 'audio/ogg']),
        'api.elevenlabs.io/v2/voices*' => Http::response(['voices' => [['voice_id' => 'abc123', 'name' => 'Badr']]]),
    ]);
    $tts = new ElevenLabsTextToSpeech;

    expect($tts->isConfigured())->toBeFalse()
        ->and($tts->isConfigured('abc123'))->toBeTrue()
        ->and($tts->speak('مرحبا بيك', 'abc123'))->toBe('OggS...')
        ->and($tts->voices())->toBe([['id' => 'abc123', 'name' => 'Badr']]);

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.elevenlabs.io/v1/text-to-speech/abc123?output_format=opus_48000_32')
        && $r['text'] === 'مرحبا بيك' && $r['model_id'] === 'eleven_v3' && $r->hasHeader('xi-api-key', 'xi-test'));
});

test('the voice says الكرا and الشرا the Moroccan way, whole words only', function () {
    expect(SpokenDarija::forVoice('بغيتي للكرا ولا للشرا؟ الكرا بالشهر، كرا مزيان. شراب كراتي'))
        ->toBe('بغيتي للكْراء ولا للشّراء؟ الكْراء بالشهر، كْراء مزيان. شراب كراتي');

    BotSettings::editable()->fill(['ai_voice_id' => 'voiceBadr'])->save();
    $this->brain->then('واش بغيتي للكرا؟');
    ($this->receive)(['type' => 'audio', 'audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg', 'voice' => true]]);
    expect($this->voice->spoken[0]['text'])->toBe('واش بغيتي للكْراء؟')
        ->and(($this->conversation)()->messages()->latest('id')->first()->body)->toBe('واش بغيتي للكرا؟');
});

test('hand_off alerts the team but the agent keeps answering the customer', function () {
    $this->brain
        ->then('', [['name' => 'hand_off', 'input' => ['reason' => 'سول على الكريدي']]])
        ->then('واخا، واحد من الفريق غادي يتاصل بيك 🙏');
    ($this->text)('بغيت نشري بالكريدي');
    $c = ($this->conversation)();
    expect($c->bot_step)->toBe('ai')
        ->and($c->ai_enabled)->toBeTrue()
        ->and(ConversationNote::where('conversation_id', $c->id)->sole()->body)->toContain('سول على الكريدي');

    $this->brain->then('الثمن ديال الشقة اللي صيفطت ليك هو 600.000 درهم.');
    ($this->text)('شحال؟');
    expect(end($this->fake->texts)['body'])->toBe('الثمن ديال الشقة اللي صيفطت ليك هو 600.000 درهم.')
        ->and($this->brain->calls)->toHaveCount(3);
});

test('a message that arrives while the agent is writing is answered too', function () {
    $this->brain->then('مرحبا بيك 😊 واش باغي تشري ولا تكري؟');
    ($this->text)('salam');
    $c = ($this->conversation)();

    // The customer writes "شحال؟" while the agent is still writing its reply to "بغيت نشري شقة".
    $this->brain
        ->then('مزيان! فاش حي؟', [], null, function () use ($c) {
            $this->travel(2)->seconds();
            Message::factory()->create(['conversation_id' => $c->id, 'body' => 'شحال؟', 'occurred_at' => now()]);
        })
        ->then('على حسب الحي والمساحة، غالبا بين 50 و 100 مليون. فاش حي باغي؟');
    ($this->text)('بغيت نشري شقة');

    // Its own job runs once the first reply is out.
    $late = Message::where('conversation_id', $c->id)->where('body', 'شحال؟')->sole();
    (new RunAiAgentReply($c->id, $late->id))->handle(app(AiAgent::class));

    expect(end($this->fake->texts)['body'])->toBe('على حسب الحي والمساحة، غالبا بين 50 و 100 مليون. فاش حي باغي؟')
        ->and($this->brain->lastUserText())->toContain('شحال؟')->not->toContain('بغيت نشري شقة');
});

test('when the model fails or says nothing, the customer still gets an answer', function () {
    $this->brain->fails();
    ($this->text)('بغيت نشري شقة');
    $c = ($this->conversation)();
    expect(end($this->fake->texts)['body'])->toContain('خلي لينا سميتك ونمرة التيليفون')
        ->and($c->bot_step)->toBe('ai') // it tries again on the next message
        ->and(ConversationNote::where('conversation_id', $c->id)->latest('id')->first()->body)->toContain('خطأ تقني');

    $count = count($this->fake->texts);
    $this->brain->then(''); // an empty turn
    ($this->text)('كريم');
    expect($this->fake->texts)->toHaveCount($count + 1)
        ->and(end($this->fake->texts)['body'])->toContain('الفريق ديالنا غادي يتصل بيك');
});

test('a customer left without an answer on an old chat is answered by the agent', function () {
    // A chat the team started by hand, before the agent: the bot is off on it.
    ($this->text)('salam');
    $c = ($this->conversation)();
    $c->forceFill(['bot_step' => 'off', 'ai_enabled' => false])->save();
    app(WhatsAppMessenger::class)->sendText($c, 'مرحبا بيك فـ Khadmatona، واش كتقلب على الشرا ولا الكرا؟', MessageSenderType::Agent, $this->admin);
    $this->travel(3)->hours();
    $calls = count($this->brain->calls);

    // At night the customer answers and nobody from the team is there.
    $this->brain->then('مرحبا! واش غادي يكون الخلاص كاش ولا بالكريدي؟');
    ($this->text)('بغيت نشري برطمة فالداوديات');

    $c->refresh();
    expect($c->bot_step)->toBe('ai')
        ->and($this->brain->calls)->toHaveCount($calls + 1)
        ->and(end($this->fake->texts)['body'])->toBe('مرحبا! واش غادي يكون الخلاص كاش ولا بالكريدي؟')
        ->and($this->brain->lastUserText())->toContain('waiting without an answer')
        ->and(ConversationNote::where('conversation_id', $c->id)->latest('id')->first()->body)->toContain('بقى كيتسنى');

    // A commercial writes: the agent stops again.
    app(WhatsAppMessenger::class)->sendText($c, 'سلام، أنا لبنى', MessageSenderType::Agent, $this->admin);
    ($this->text)('اوكي');
    expect($c->fresh()->bot_step)->toBe('handoff');
});

test('no takeover when the team answered in time, or the agent is off', function () {
    ($this->text)('salam');
    $c = ($this->conversation)();
    $c->forceFill(['bot_step' => 'off', 'ai_enabled' => false])->save();
    $inbound = Message::factory()->create(['conversation_id' => $c->id, 'body' => 'Kridi']);
    app(WhatsAppMessenger::class)->sendText($c, 'واخا، نعيطو ليك', MessageSenderType::Agent, $this->admin);
    $calls = count($this->brain->calls);

    app(AiAgent::class)->takeOverIfUnanswered($c->fresh(), $inbound->id);
    expect($c->fresh()->bot_step)->toBe('off')->and($this->brain->calls)->toHaveCount($calls);

    BotSettings::editable()->fill(['ai_enabled' => false])->save();
    ($this->text)('Kridi');
    expect(($this->conversation)()->bot_step)->toBe('off')->and($this->brain->calls)->toHaveCount($calls);
});

test('after the button bot finished, a new question gets an answer from the agent', function () {
    BotSettings::editable()->fill(['ai_scope' => 'meta'])->save();
    ($this->text)('salam');
    $c = ($this->conversation)();
    $c->forceFill(['bot_step' => 'done', 'ai_enabled' => false])->save();
    $this->travel(20)->hours();

    $this->brain->then('مرحبا بيك من جديد 😊 كيفاش نقدر نعاونك؟');
    ($this->text)('السلام عليكم ؟؟؟');
    expect($c->fresh()->bot_step)->toBe('ai')
        ->and(end($this->fake->texts)['body'])->toBe('مرحبا بيك من جديد 😊 كيفاش نقدر نعاونك؟');
});

test('the prompt covers bank loans and never-silent answers', function () {
    $system = app(AgentPrompt::class)->system();
    expect($system)->toContain('answer EVERY customer message')
        ->toContain('FOGARIM')
        ->toContain('Daam Sakane')
        ->toContain('not a bank');
});

test('with the bots set to "evening", the agent answers only from 19:00 to 09:00 and leaves a summary in the morning', function () {
    BotSettings::editable()->fill(['hours' => 'evening', 'ai_scope' => 'all'])->save();

    // 11:00 in Marrakech: the team answers, not the agent.
    ($this->text)('salam');
    expect(($this->conversation)()->bot_step)->toBeNull()->and($this->brain->calls)->toBe([]);

    // 21:00: a new customer gets the agent, which collects their details.
    $this->travelTo('2026-12-14 20:00:00');
    $this->brain
        ->then('', [['name' => 'save_customer_details', 'input' => ['name' => 'Karim', 'intent' => 'buy', 'budget' => '80 مليون', 'notes' => 'كريدي']]])
        ->then('شكرا كريم 🙏 الفريق غادي يعيط ليك غدا فالصباح.');
    ($this->text)('بغيت نشري شقة ب 80 مليون بالكريدي، سميتي كريم', '212600000020', false);
    $night = Conversation::where('wa_id', '212600000020')->first();
    expect($night->bot_step)->toBe('ai')->and(end($this->fake->texts)['body'])->toContain('غدا فالصباح');

    // 09:30 the next day: the customer writes again, the agent stops and leaves the summary.
    $this->travelTo('2026-12-15 08:30:00');
    $calls = count($this->brain->calls);
    ($this->text)('واش كاين شي جديد؟', '212600000020', false);
    $night->refresh();
    expect($night->bot_step)->toBe('handoff')
        ->and($this->brain->calls)->toHaveCount($calls)
        ->and(ConversationNote::where('conversation_id', $night->id)->latest('id')->first()->body)
        ->toContain('الصباح')->toContain('Karim')->toContain('80 مليون')->toContain('كريدي');
});

test('the prompt makes collecting the lead details the main goal', function () {
    expect(app(AgentPrompt::class)->system())
        ->toContain('every lead is organised with its details');
});

test('at night the first answer comes after 5 minutes, then the chat goes at normal pace', function () {
    $this->travelTo('2026-12-14 21:00:00'); // 22:00 in Marrakech
    ($this->text)('salam');
    $c = ($this->conversation)();
    $inbound = $c->messages()->latest('id')->first();

    Queue::fake();
    app(AiAgent::class)->start($c, $inbound);
    Queue::assertPushed(RunAiAgentReply::class,
        fn ($job) => now()->diffInSeconds($job->delay) >= 299);

    // Once the agent has answered, the next replies are quick.
    app(WhatsAppMessenger::class)->sendText($c, 'مرحبا بيك', MessageSenderType::Ai);
    Queue::fake();
    app(AiAgent::class)->queue($inbound);
    Queue::assertPushed(RunAiAgentReply::class,
        fn ($job) => now()->diffInSeconds($job->delay) < 60);
});
