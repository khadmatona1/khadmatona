<?php

use App\Models\User;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Domain\Support\LeadSource;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    Role::findOrCreate('SeniorCommercial');

    config(['services.whatsapp.access_token' => null, 'services.whatsapp.phone_number_id' => null, 'app.url' => 'https://khadmatona.test']);
    Http::fake(['*' => Http::response(['id' => 'x', 'wamid' => 'wamid.X'], 200)]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->amina = User::factory()->create(['name' => 'Amina']);
    $this->amina->assignRole('SeniorCommercial');

    $this->number = WhatsAppNumber::create(['provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456', 'phone_number_id' => '212660628693', 'display_phone' => '+212660628693', 'user_id' => $this->amina->id]);
    $this->number->forceFill(['webhook_secret' => 'whsec_test_123', 'webhook_configured_at' => now()])->save();

    $this->inbound = function (string $from, string $wamid, string $text, ?array $referral = null) {
        $msg = ['id' => 'yc_'.$wamid, 'wamid' => $wamid, 'from' => '+'.$from, 'to' => '+212660628693', 'customerProfile' => ['name' => 'Client '.$from],
            'sendTime' => now()->toIso8601String(), 'type' => 'text', 'text' => ['body' => $text]] + ($referral ? ['referral' => $referral] : []);
        $body = json_encode(['id' => 'evt_'.$wamid, 'type' => 'whatsapp.inbound_message.received', 'apiVersion' => 'v2', 'createTime' => now()->toIso8601String(), 'whatsappInboundMessage' => $msg]);
        $t = (string) time();

        return $this->call('POST', '/api/v1/webhooks/whatsapp/ycloud/'.$this->number->webhook_token, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_YCLOUD_SIGNATURE' => 't='.$t.',s='.hash_hmac('sha256', $t.'.'.$body, 'whsec_test_123'),
        ], $body)->assertOk();
    };
});

test('detects the source from an ad referral or the REF tag of our links', function () {
    expect(LeadSource::detect('Salam', ['source_id' => '1']))->toBe('meta')
        ->and(LeadSource::detect('السلام، شفت الإعلان ديالكم فجوجل (REF: GG)'))->toBe('google')
        ->and(LeadSource::detect('salam (REF: TT)'))->toBe('tiktok')
        ->and(LeadSource::detect('شفت الموقع (REF: SITE)'))->toBe('site')
        ->and(LeadSource::detect('Bonjour'))->toBe('direct')
        ->and(LeadSource::detect(null))->toBe('direct')
        ->and(LeadSource::detect('Bonjour ! Puis-je en savoir plus à ce sujet ?'))->toBe('meta')
        ->and(LeadSource::detect('Hello! Can I get more info on this?'))->toBe('meta')
        ->and(LeadSource::detect('مرحبًا! هل يمكنني الحصول على مزيد من المعلومات حول هذا؟'))->toBe('meta');
});

test('inbound messages tag the conversation, the inbox separates and counts them by source', function () {
    ($this->inbound)('212611000001', 'wamid.A', 'Salam, prix ?', ['source_id' => '120253505099610071', 'source_type' => 'ad']);
    ($this->inbound)('212611000002', 'wamid.B', 'السلام (REF: GG)');
    ($this->inbound)('212611000003', 'wamid.C', 'salam (REF: TT)');
    ($this->inbound)('212611000004', 'wamid.D', 'شفت الموقع (REF: SITE)');
    ($this->inbound)('212611000005', 'wamid.E', 'Bonjour');
    // A first-touch source is kept; "direct" is upgraded by a later tracked message.
    ($this->inbound)('212611000002', 'wamid.F', 'salam (REF: TT)');
    ($this->inbound)('212611000005', 'wamid.G', 'شفت الموقع (REF: SITE)');

    expect(Conversation::where('wa_id', '212611000001')->value('lead_source'))->toBe('meta')
        ->and(Conversation::where('wa_id', '212611000002')->value('lead_source'))->toBe('google')
        ->and(Conversation::where('wa_id', '212611000003')->value('lead_source'))->toBe('tiktok')
        ->and(Conversation::where('wa_id', '212611000005')->value('lead_source'))->toBe('site');

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/crm/counts')->assertOk()
        ->assertJsonPath('data.sources', ['meta' => 1, 'google' => 1, 'tiktok' => 1, 'site' => 2, 'team' => 0, 'direct' => 0]);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/conversations?filter[lead_source]=google')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.lead_source', 'google');

    // Admin can correct a source.
    $id = Conversation::where('wa_id', '212611000003')->value('id');
    $this->actingAs($this->admin)->patchJson("/api/v1/whatsapp/conversations/{$id}", ['lead_source' => 'meta'])->assertOk()->assertJsonPath('data.lead_source', 'meta');
    $this->actingAs($this->admin)->patchJson("/api/v1/whatsapp/conversations/{$id}", ['lead_source' => 'myspace'])->assertUnprocessable();
});

test('conversations without a source count as direct', function () {
    Conversation::factory()->create(['lead_source' => null, 'assigned_user_id' => $this->amina->id]);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/conversations?filter[lead_source]=direct')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.lead_source', 'direct');
});

test('a conversation our team started is "team", and an ad message later upgrades it', function () {
    $conversation = Conversation::factory()->create(['wa_id' => '212611000009', 'phone' => '212611000009', 'business_phone_number_id' => '212660628693', 'lead_source' => null]);
    $conversation->messages()->create(['direction' => 'outbound', 'sender_type' => 'agent', 'wa_message_id' => 'wamid.OUT9', 'type' => 'text', 'body' => 'Bonjour', 'status' => 'sent', 'occurred_at' => now()->subHour()]);

    ($this->inbound)('212611000009', 'wamid.H', 'Oui merci');
    expect($conversation->refresh()->lead_source)->toBe('team');

    ($this->inbound)('212611000009', 'wamid.I', 'salam (REF: GG)');
    expect($conversation->refresh()->lead_source)->toBe('google');
});
