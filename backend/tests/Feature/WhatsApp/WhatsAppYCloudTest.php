<?php

use App\Models\User;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    Role::findOrCreate('SeniorCommercial');

    // Meta's own Cloud API is NOT configured: everything goes through YCloud.
    config(['services.whatsapp.access_token' => null, 'services.whatsapp.phone_number_id' => null, 'app.url' => 'https://khadmatona.test']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->amina = User::factory()->create(['name' => 'Amina']);
    $this->amina->assignRole('SeniorCommercial');

    $this->endpointReplies = [];
    Http::fake([
        'api.ycloud.com/v2/webhookEndpoints*' => fn () => array_shift($this->endpointReplies) ?? Http::response(['id' => 'we_1', 'secret' => 'whsec_test_123'], 200),
        'api.ycloud.com/v2/whatsapp/messages/sendDirectly' => Http::response(['id' => 'yc_1', 'wamid' => 'wamid.OUT1', 'status' => 'sent']),
        'api.ycloud.com/v2/whatsapp/media/download/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
        '*' => Http::response([], 404),
    ]);

    $this->signed = function (WhatsAppNumber $number, array $event, ?string $secret = 'whsec_test_123') {
        $body = json_encode($event);
        $t = (string) time();
        $sig = 't='.$t.',s='.hash_hmac('sha256', $t.'.'.$body, (string) $secret);

        return $this->call('POST', '/api/v1/webhooks/whatsapp/ycloud/'.$number->webhook_token, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_YCLOUD_SIGNATURE' => $sig,
        ], $body);
    };
});

test('admin adds the YCloud number: key encrypted and hidden, webhook endpoint created with its secret', function () {
    $response = $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', [
        'provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456', 'display_phone' => '06 60 62 86 93', 'user_id' => $this->amina->id,
    ])->assertCreated()
        ->assertJsonPath('data.provider', 'ycloud')
        ->assertJsonPath('data.phone_number_id', '212660628693')
        ->assertJsonPath('data.webhook_error', null);

    expect($response->getContent())->not->toContain('yc-secret-key-123456')->not->toContain('whsec_test_123');

    $number = WhatsAppNumber::first();
    expect($number->webhook_endpoint_id)->toBe('we_1')
        ->and($number->webhook_secret)->toBe('whsec_test_123')
        ->and($number->webhook_configured_at)->not->toBeNull();

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.ycloud.com/v2/webhookEndpoints'
        && $r->header('X-API-Key')[0] === 'yc-secret-key-123456'
        && $r['url'] === 'https://khadmatona.test/api/v1/webhooks/whatsapp/ycloud/'.$number->webhook_token
        && in_array('whatsapp.inbound_message.received', $r['enabledEvents'], true));

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/status')->assertJsonPath('data.configured', true);

    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456'])
        ->assertUnprocessable()->assertJsonValidationErrors('display_phone');
    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['provider' => 'ycloud', 'api_key' => 'yc-other-key-123456', 'display_phone' => '+212660628693'])
        ->assertUnprocessable()->assertJsonValidationErrors('display_phone');
});

test('a refused echo event falls back to messages + statuses only', function () {
    $this->endpointReplies = [Http::response(['error' => ['message' => 'invalid enabledEvents']], 400)];

    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', [
        'provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456', 'display_phone' => '+212660628693',
    ])->assertCreated()->assertJsonPath('data.webhook_error', null);

    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'webhookEndpoints') && ! in_array('whatsapp.smb.message.echoes', $r['enabledEvents'], true));
});

test('YCloud webhook: signed inbound from an ad, phone echo, status, media and reply all flow through the CRM', function () {
    $number = WhatsAppNumber::create(['provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456', 'phone_number_id' => '212660628693', 'display_phone' => '+212660628693', 'user_id' => $this->amina->id]);
    $number->forceFill(['webhook_secret' => 'whsec_test_123', 'webhook_configured_at' => now()])->save();

    $inbound = ['id' => 'evt_1', 'type' => 'whatsapp.inbound_message.received', 'apiVersion' => 'v2', 'createTime' => now()->toIso8601String(),
        'whatsappInboundMessage' => [
            'id' => 'yc_in_1', 'wamid' => 'wamid.IN1', 'wabaId' => 'W', 'from' => '+212611223344', 'to' => '+212660628693',
            'customerProfile' => ['name' => 'Client Pub'], 'sendTime' => now()->toIso8601String(), 'type' => 'text', 'text' => ['body' => 'Salam, prix ?'],
            'referral' => ['source_id' => '120253505099610071', 'source_type' => 'ad', 'ctwa_clid' => 'abc'],
        ]];

    // Wrong signature is refused.
    ($this->signed)($number, $inbound, 'not-the-secret')->assertForbidden();
    expect(Message::count())->toBe(0);

    ($this->signed)($number, $inbound)->assertOk();

    $conversation = Conversation::where('wa_id', '212611223344')->firstOrFail();
    expect($conversation->business_phone_number_id)->toBe('212660628693')
        ->and($conversation->assigned_user_id)->toBe($this->amina->id)
        ->and($conversation->contact_name)->toBe('Client Pub')
        ->and($conversation->messages()->first()->payload['referral']['source_id'])->toBe('120253505099610071');

    // Typed on the phone app.
    ($this->signed)($number, ['id' => 'evt_2', 'type' => 'whatsapp.smb.message.echoes', 'apiVersion' => 'v2', 'createTime' => now()->toIso8601String(),
        'whatsappMessage' => ['id' => 'yc_2', 'wamid' => 'wamid.ECHO1', 'from' => '+212660628693', 'to' => '+212611223344', 'type' => 'text', 'text' => ['body' => 'Bonjour !'], 'sendTime' => now()->toIso8601String()]])->assertOk();

    $echo = Message::where('wa_message_id', 'wamid.ECHO1')->firstOrFail();
    expect($echo->direction)->toBe(MessageDirection::Outbound)->and($echo->body)->toBe('Bonjour !');

    // Reply from the CRM via YCloud, then its delivery status.
    $this->actingAs($this->amina)->postJson("/api/v1/whatsapp/conversations/{$conversation->id}/messages", ['body' => 'Merci !'])->assertCreated();
    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.ycloud.com/v2/whatsapp/messages/sendDirectly'
        && $r['from'] === '+212660628693' && $r['to'] === '+212611223344' && $r['text']['body'] === 'Merci !');

    ($this->signed)($number, ['id' => 'evt_3', 'type' => 'whatsapp.message.updated', 'apiVersion' => 'v2', 'createTime' => now()->toIso8601String(),
        'whatsappMessage' => ['id' => 'yc_1', 'wamid' => 'wamid.OUT1', 'from' => '+212660628693', 'to' => '+212611223344', 'status' => 'delivered', 'deliverTime' => now()->toIso8601String()]])->assertOk();
    expect(Message::where('wa_message_id', 'wamid.OUT1')->first()->status)->toBe(MessageStatus::Delivered);

    // Inbound photo: proxied from YCloud with the key.
    ($this->signed)($number, ['id' => 'evt_4', 'type' => 'whatsapp.inbound_message.received', 'apiVersion' => 'v2', 'createTime' => now()->toIso8601String(),
        'whatsappInboundMessage' => ['id' => 'yc_in_2', 'wamid' => 'wamid.IN2', 'from' => '+212611223344', 'to' => '+212660628693', 'type' => 'image',
            'image' => ['id' => 'm1', 'link' => 'https://api.ycloud.com/v2/whatsapp/media/download/m1', 'mime_type' => 'image/jpeg']]])->assertOk();
    $photo = Message::where('wa_message_id', 'wamid.IN2')->firstOrFail();
    $this->actingAs($this->amina)->get("/api/v1/whatsapp/messages/{$photo->id}/media")->assertOk()->assertSee('JPEGDATA');
});
