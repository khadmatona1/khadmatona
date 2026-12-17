<?php

use App\Models\User;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Domain\Support\PropertyReference;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    Role::findOrCreate('SeniorCommercial');

    config(['services.whatsapp.access_token' => null, 'services.whatsapp.phone_number_id' => null, 'app.url' => 'https://khadmatona.test', 'app.frontend_url' => 'https://khadmatona.com']);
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

test('reads the property from the site button tag or a pasted property link', function () {
    expect(PropertyReference::detect("السلام، شفت هاد العقار:\n🏠 Villa\nhttps://khadmatona.com/properties/42\n(REF: SITE · BIEN: 42)"))->toBe(42)
        ->and(PropertyReference::detect('salam https://www.khadmatona.com/properties/7?fbclid=x'))->toBe(7)
        ->and(PropertyReference::detect('bien: 15'))->toBe(15)
        ->and(PropertyReference::detect('Salam (REF: SITE)'))->toBeNull()
        ->and(PropertyReference::detect(null, 'https://khadmatona.com/properties/9'))->toBe(9);
});

test('an inbound message about a property links the conversation to it and keeps the source', function () {
    $villa = Property::factory()->create(['title' => 'Villa Palmeraie']);
    $riad = Property::factory()->create(['title' => 'Riad Médina']);

    ($this->inbound)('212611000010', 'wamid.P1', "السلام، شفت الإعلان ديالكم فجوجل وبغيت معلومات على هاد العقار:\n🏠 Villa Palmeraie\nhttps://khadmatona.com/properties/{$villa->id}\n(REF: GG · BIEN: {$villa->id})");

    $conversation = Conversation::where('wa_id', '212611000010')->firstOrFail();
    expect($conversation->property_id)->toBe($villa->id)->and($conversation->lead_source)->toBe('google');

    $this->actingAs($this->amina)->getJson("/api/v1/whatsapp/conversations/{$conversation->id}")->assertOk()
        ->assertJsonPath('data.property_title', 'Villa Palmeraie')
        ->assertJsonPath('data.property_url', 'https://khadmatona.com/properties/'.$villa->id);

    // A later message about another property moves the link; an unknown id is ignored.
    ($this->inbound)('212611000010', 'wamid.P2', "w hada? https://khadmatona.com/properties/{$riad->id}");
    expect($conversation->fresh()->property_id)->toBe($riad->id);
    ($this->inbound)('212611000010', 'wamid.P3', '(REF: SITE · BIEN: 999999)');
    expect($conversation->fresh()->property_id)->toBe($riad->id);
});

test('a click-to-WhatsApp ad shows its link and text on the message', function () {
    ($this->inbound)('212611000011', 'wamid.AD', 'Salam', ['source_type' => 'ad', 'source_id' => '1202', 'source_url' => 'https://fb.me/abc', 'headline' => 'Appartement Guéliz', 'body' => '3 chambres, 950 000 DH']);

    $id = Conversation::where('wa_id', '212611000011')->value('id');
    $this->actingAs($this->amina)->getJson("/api/v1/whatsapp/conversations/{$id}/messages")->assertOk()
        ->assertJsonPath('data.0.ad.source_url', 'https://fb.me/abc')
        ->assertJsonPath('data.0.ad.headline', 'Appartement Guéliz');
});
