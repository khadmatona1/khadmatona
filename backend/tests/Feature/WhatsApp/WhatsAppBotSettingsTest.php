<?php

use App\Models\User;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Application\LeadBot\LeadBotTexts;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Models\BotFile;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeWhatsAppGateway;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    config([
        'app.frontend_url' => 'https://khadmatona.com',
        'services.whatsapp.phone_number_id' => '111222333',
        'services.whatsapp.lead_bot.enabled' => true,
        'services.whatsapp.lead_bot.hours' => 'always',
        'services.whatsapp.lead_bot.free_monthly_limit' => 900,
        'services.whatsapp.lead_bot.followup_template' => null,
    ]);
    $this->travelTo('2026-12-14 10:00:00'); // 11:00 in Marrakech

    $this->fake = new FakeWhatsAppGateway;
    $this->app->instance(WhatsAppGateway::class, $this->fake);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->commercial = User::factory()->create();
    $this->commercial->assignRole('Commercial');

    $this->seq = 0;
    $this->receive = function (array $message, string $from = '212612345678') {
        app(InboundWebhookProcessor::class)->process(['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '111222333'],
            'contacts' => [['profile' => ['name' => 'Yasmine'], 'wa_id' => $from]],
            'messages' => [$message + ['from' => $from, 'id' => 'wamid.IN'.++$this->seq, 'timestamp' => (string) now()->timestamp]],
        ]]]]]]);
    };
    $this->text = fn (string $body, string $from = '212612345678') => ($this->receive)(['type' => 'text', 'text' => ['body' => $body]], $from);
    $this->tap = fn (string $id) => ($this->receive)(['type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => $id, 'title' => 'x']]]);
});

test('only the admin opens the bot page; it lists every text with its default', function () {
    $this->actingAs($this->commercial)->getJson('/api/v1/whatsapp/lead-bot')->assertForbidden();

    $res = $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/lead-bot')->assertOk();
    expect($res->json('data.enabled'))->toBeTrue()
        ->and($res->json('data.hours'))->toBe('always')
        ->and($res->json('data.pdf'))->toBeNull()
        ->and(collect($res->json('data.texts'))->pluck('key'))->toContain('welcome', 'ask_name', 'done', 'matches_intro')
        ->and(collect($res->json('data.texts'))->firstWhere('key', 'welcome')['customized'])->toBeFalse();
});

test('texts edited on the page are what the bot sends; {name} is filled in', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['texts' => [
        'welcome' => 'مرحبا بيك فخدمتنا! شنو بغيتي؟',
        'done' => 'بارك الله فيك {name}، غادي نعيطو ليك.',
        'ask_type' => app(LeadBotTexts::class)->get('ask_type'), // unchanged = not stored
        'unknown_key' => 'ignored',
    ]])->assertOk()
        ->assertJsonPath('data.texts.0.customized', true);

    ($this->text)('salam');
    expect(end($this->fake->interactives)['interactive']['body']['text'])->toContain('مرحبا بيك فخدمتنا! شنو بغيتي؟');

    ($this->tap)('sell');
    ($this->tap)('apartment');
    ($this->tap)('gueliz');
    ($this->text)('Ahmed 0612345678');
    expect(end($this->fake->texts)['body'])->toBe('بارك الله فيك Ahmed، غادي نعيطو ليك.');

    // Resetting to empty brings the default back.
    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['texts' => ['welcome' => '']])
        ->assertJsonPath('data.texts.0.customized', false);
});

test('the page switches the bot off or to evening only, over the server setting', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['enabled' => false])->assertJsonPath('data.enabled', false);
    ($this->text)('salam', '212600000001');
    expect(Conversation::where('wa_id', '212600000001')->first()->bot_step)->toBeNull();

    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['enabled' => true, 'hours' => 'evening'])->assertOk();
    ($this->text)('salam', '212600000002'); // 11:00: the team answers
    expect(Conversation::where('wa_id', '212600000002')->first()->bot_step)->toBeNull();

    $this->travelTo('2026-12-14 19:30:00');
    ($this->text)('salam', '212600000003');
    expect(Conversation::where('wa_id', '212600000003')->first()->bot_step)->toBe('intent');

    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['hours' => 'night'])->assertUnprocessable();
});

test('the uploaded PDF is served on a secret link and sent by the bot after its thank-you', function () {
    $pdf = UploadedFile::fake()->createWithContent('Catalogue Khadmatona.pdf', "%PDF-1.4\n%fake catalogue\n");
    $this->actingAs($this->commercial)->post('/api/v1/whatsapp/lead-bot/pdf', ['file' => $pdf], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($this->admin)->post('/api/v1/whatsapp/lead-bot/pdf', ['file' => UploadedFile::fake()->create('x.png', 10, 'image/png')], ['Accept' => 'application/json'])->assertUnprocessable();

    $res = $this->actingAs($this->admin)->post('/api/v1/whatsapp/lead-bot/pdf', ['file' => $pdf], ['Accept' => 'application/json'])->assertOk();
    $url = $res->json('data.pdf.url');
    expect($url)->toStartWith('https://khadmatona.com/api/v1/whatsapp/bot-file/')->toEndWith('/catalogue-khadmatona.pdf')
        ->and($res->json('data.pdf.name'))->toBe('Catalogue Khadmatona.pdf');

    $this->actingAs($this->admin)->putJson('/api/v1/whatsapp/lead-bot', ['pdf_caption' => 'الكتالوج ديالنا 📄'])->assertOk();

    // Public link, no login needed (WhatsApp downloads it).
    auth()->forgetGuards();
    $path = substr($url, strlen('https://khadmatona.com'));
    $file = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($file->getContent())->toStartWith('%PDF-1.4');
    $this->get('/api/v1/whatsapp/bot-file/'.str_repeat('a', 48).'/x.pdf')->assertNotFound();

    ($this->text)('salam');
    ($this->tap)('sell');
    ($this->tap)('apartment');
    ($this->tap)('gueliz');
    ($this->text)('Ahmed');
    expect($this->fake->documents)->toHaveCount(1)
        ->and($this->fake->documents[0])->toMatchArray(['link' => $url, 'filename' => 'Catalogue Khadmatona.pdf', 'caption' => 'الكتالوج ديالنا 📄']);

    // Replacing removes the old file; deleting stops sending.
    $this->actingAs($this->admin)->post('/api/v1/whatsapp/lead-bot/pdf', ['file' => $pdf], ['Accept' => 'application/json'])->assertOk();
    expect(BotFile::count())->toBe(1);
    $this->actingAs($this->admin)->deleteJson('/api/v1/whatsapp/lead-bot/pdf')->assertOk()->assertJsonPath('data.pdf', null);
    expect(BotFile::count())->toBe(0);
});
