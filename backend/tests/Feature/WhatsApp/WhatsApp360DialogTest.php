<?php

use App\Models\User;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Infrastructure\Dialog360Gateway;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    Role::findOrCreate('SeniorCommercial');

    // Meta's own Cloud API is NOT configured: everything goes through 360dialog.
    config(['services.whatsapp.access_token' => null, 'services.whatsapp.phone_number_id' => null, 'app.url' => 'https://khadmatona.test']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->amina = User::factory()->create(['name' => 'Amina']);
    $this->amina->assignRole('SeniorCommercial');

    $this->webhookReplies = [];
    Http::fake([
        'waba-v2.360dialog.io/v1/configs/webhook' => fn () => array_shift($this->webhookReplies) ?? Http::response(['url' => 'ok'], 201),
        'waba-v2.360dialog.io/messages' => Http::response(['messages' => [['id' => 'wamid.OUT1']]]),
        '*' => Http::response([], 404),
    ]);
});

function inboundPayload(string $field, array $value): array
{
    return ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'WABA', 'changes' => [['field' => $field, 'value' => [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '212660628693', 'phone_number_id' => '555000111'],
        ...$value,
    ]]]]]];
}

test('admin adds a 360dialog number: key stored encrypted, never returned, webhook pointed at us', function () {
    $response = $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', [
        'provider' => '360dialog', 'api_key' => 'secret-key-1234567890', 'label' => 'Pubs 93', 'user_id' => $this->amina->id,
    ])->assertCreated()
        ->assertJsonPath('data.provider', '360dialog')
        ->assertJsonPath('data.has_api_key', true)
        ->assertJsonPath('data.webhook_error', null);

    expect($response->getContent())->not->toContain('secret-key-1234567890');

    $number = WhatsAppNumber::first();
    expect($number->webhook_configured_at)->not->toBeNull()
        ->and($number->getRawOriginal('api_key'))->not->toBe('secret-key-1234567890')
        ->and($number->api_key)->toBe('secret-key-1234567890');

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://waba-v2.360dialog.io/v1/configs/webhook'
        && $r->header('D360-API-KEY')[0] === 'secret-key-1234567890'
        && $r['url'] === 'https://khadmatona.test/api/v1/webhooks/whatsapp/360dialog/'.$number->webhook_token);

    // Status: the CRM now counts as connected.
    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/status')->assertJsonPath('data.configured', true);

    // A Meta number still needs its Phone Number ID; a 360dialog one needs a key.
    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['provider' => 'meta'])->assertUnprocessable()->assertJsonValidationErrors('phone_number_id');
    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['provider' => '360dialog'])->assertUnprocessable()->assertJsonValidationErrors('api_key');
});

test('360dialog webhook: token authenticates, learns the number, stores inbound + phone-app echoes, replies go out via 360dialog', function () {
    $number = WhatsAppNumber::create(['provider' => '360dialog', 'api_key' => 'secret-key-1234567890', 'user_id' => $this->amina->id]);

    $this->postJson('/api/v1/webhooks/whatsapp/360dialog/'.str_repeat('x', 48), [])->assertForbidden();

    $this->postJson('/api/v1/webhooks/whatsapp/360dialog/'.$number->webhook_token, inboundPayload('messages', [
        'contacts' => [['wa_id' => '212611223344', 'profile' => ['name' => 'Client Pub']]],
        'messages' => [['from' => '212611223344', 'id' => 'wamid.IN1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Salam, prix ?'],
            'referral' => ['source_id' => '120253505099610071', 'source_type' => 'ad', 'ctwa_clid' => 'abc']]],
    ]))->assertOk();

    $number->refresh();
    expect($number->phone_number_id)->toBe('555000111')
        ->and($number->display_phone)->toBe('212660628693')
        ->and($number->last_webhook_at)->not->toBeNull();

    $conversation = Conversation::where('wa_id', '212611223344')->firstOrFail();
    expect($conversation->business_phone_number_id)->toBe('555000111')
        ->and($conversation->assigned_user_id)->toBe($this->amina->id)
        ->and($conversation->messages()->first()->payload['referral']['source_id'])->toBe('120253505099610071');

    // The commercial answered from the phone app: shown as outbound in the CRM.
    $this->postJson('/api/v1/webhooks/whatsapp/360dialog/'.$number->webhook_token, inboundPayload('smb_message_echoes', [
        'message_echoes' => [['from' => '212660628693', 'to' => '212611223344', 'id' => 'wamid.ECHO1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Bonjour, 1 200 000 DH']]],
    ]))->assertOk();

    $echo = Message::where('wa_message_id', 'wamid.ECHO1')->firstOrFail();
    expect($echo->direction)->toBe(MessageDirection::Outbound)
        ->and($echo->conversation_id)->toBe($conversation->id)
        ->and($echo->payload['from_phone_app'])->toBeTrue();

    // Reply from the CRM goes through 360dialog with the number's key.
    $this->actingAs($this->amina)->postJson("/api/v1/whatsapp/conversations/{$conversation->id}/messages", ['body' => 'Merci !'])->assertCreated();

    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://waba-v2.360dialog.io/messages'
        && $r->header('D360-API-KEY')[0] === 'secret-key-1234567890'
        && $r['to'] === '212611223344' && $r['text']['body'] === 'Merci !');
});

test('media URLs are fetched through the 360dialog host', function () {
    expect(Dialog360Gateway::proxiedMediaUrl('https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1&ext=2&hash=3'))
        ->toBe('https://waba-v2.360dialog.io/whatsapp_business/attachments/?mid=1&ext=2&hash=3');
});

test('a webhook failure is reported on the number and can be retried', function () {
    $this->webhookReplies = [Http::response(['error' => ['message' => 'Invalid API key']], 401)];

    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['provider' => '360dialog', 'api_key' => 'wrong-key-123456'])
        ->assertCreated()->assertJsonPath('data.webhook_error', 'Invalid API key');

    $number = WhatsAppNumber::first();
    $this->actingAs($this->admin)->postJson("/api/v1/whatsapp/numbers/{$number->id}/webhook")
        ->assertOk()->assertJsonPath('data.webhook_error', null);

    expect(app(WhatsAppGateway::class)->isConfigured())->toBeTrue();
});
