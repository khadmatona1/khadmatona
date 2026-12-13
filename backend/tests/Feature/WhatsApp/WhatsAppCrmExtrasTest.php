<?php

use App\Core\Notification\Notifications\WhatsAppUnanswered;
use App\Core\Support\Contracts\PropertyDirectory;
use App\Models\User;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Models\BlacklistedNumber;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeWhatsAppGateway;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    Role::findOrCreate('SeniorCommercial');

    $this->fake = new FakeWhatsAppGateway;
    $this->app->instance(WhatsAppGateway::class, $this->fake);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->amina = User::factory()->create(['name' => 'Amina']);
    $this->amina->assignRole('SeniorCommercial');
    $this->hayat = User::factory()->create(['name' => 'Hayat']);
    $this->hayat->assignRole('Commercial');

    $this->conversation = Conversation::factory()->create([
        'assigned_user_id' => $this->amina->id, 'contact_name' => 'Yassine B.', 'wa_id' => '212600000001',
        'last_inbound_at' => now(), 'last_message_at' => now(),
    ]);
});

test('tags are saved, listed and filter the inbox', function () {
    $url = "/api/v1/whatsapp/conversations/{$this->conversation->id}/details";
    $this->actingAs($this->amina)->putJson($url, ['tags' => ['Achat', ' Gueliz ', 'Achat']])
        ->assertOk()->assertJsonPath('data.tags', ['Achat', 'Gueliz']);
    $this->actingAs($this->hayat)->putJson($url, ['tags' => ['x']])->assertForbidden();

    Conversation::factory()->create(['assigned_user_id' => $this->amina->id, 'tags' => ['Location']]);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/crm/tags')->assertOk()->assertJsonCount(3, 'data');
    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/conversations?filter[tag]=Achat')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->conversation->id);
});

test('internal notes: the team writes them, only the author or an admin deletes', function () {
    $url = "/api/v1/whatsapp/conversations/{$this->conversation->id}/notes";
    $id = $this->actingAs($this->amina)->postJson($url, ['body' => 'Veut voir samedi'])->assertCreated()
        ->assertJsonPath('data.author', 'Amina')->json('data.id');

    $this->actingAs($this->amina)->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Veut voir samedi');
    $this->actingAs($this->hayat)->getJson($url)->assertForbidden();
    $this->actingAs($this->hayat)->deleteJson("/api/v1/whatsapp/notes/{$id}")->assertForbidden();
    $this->actingAs($this->admin)->deleteJson("/api/v1/whatsapp/notes/{$id}")->assertOk();
});

test('a blocked number leaves the inbox and its new messages are ignored until unblocked', function () {
    $this->actingAs($this->amina)->postJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/block", ['reason' => 'Spam'])
        ->assertOk();

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/conversations')->assertJsonCount(0, 'data');
    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/crm/counts')->assertJsonPath('data.counts.nouveau', 0);
    $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/conversations?filter[blocked]=1')->assertJsonCount(1, 'data');

    $payload = fn (string $id) => ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
        'metadata' => ['phone_number_id' => $this->fake->phoneNumberId() ?? '1'],
        'contacts' => [['wa_id' => '212600000001', 'profile' => ['name' => 'Yassine B.']]],
        'messages' => [['id' => $id, 'from' => '212600000001', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Promo !!!']]],
    ]]]]]];

    app(InboundWebhookProcessor::class)->process($payload('wamid.spam1'));
    expect(Message::count())->toBe(0);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/blacklist')->assertForbidden();
    $entry = $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/blacklist')->assertOk()->assertJsonPath('data.0.reason', 'Spam')->json('data.0.id');
    $this->actingAs($this->admin)->deleteJson("/api/v1/whatsapp/blacklist/{$entry}")->assertOk();

    expect(BlacklistedNumber::count())->toBe(0)->and($this->conversation->fresh()->blocked_at)->toBeNull();
    app(InboundWebhookProcessor::class)->process($payload('wamid.ok1'));
    expect(Message::count())->toBe(1);
});

test('a property card sends its photos with the details, and links the property', function () {
    $this->app->instance(PropertyDirectory::class, new class implements PropertyDirectory
    {
        public function titles(array $ids): array
        {
            return [7 => 'Appartement Gueliz'];
        }

        public function search(string $search): array
        {
            return [['id' => 7, 'title' => 'Appartement Gueliz']];
        }

        public function isPubliclyAvailable(int $id): bool
        {
            return true;
        }

        public function bookingListings(array $ids, int $page, string $search): array
        {
            return [];
        }

        public function financeCards(array $ids): array
        {
            return [];
        }

        public function matchListings(array $criteria, int $limit = 3): array
        {
            return [];
        }

        public function socialListing(int $id): ?array
        {
            return $id !== 7 ? null : [
                'title' => 'Appartement Gueliz', 'type' => 'apartment', 'transaction_type' => 'sale', 'price_period' => null,
                'city' => 'Marrakech', 'district' => 'Gueliz', 'price_cents' => 120000000, 'surface' => 95, 'bedrooms' => 2, 'bathrooms' => 1,
                'url' => 'https://khadmatona.com/properties/7', 'image_urls' => ['https://cdn.test/1.jpg', 'https://cdn.test/2.jpg'], 'created_at' => now()->toIso8601String(),
            ];
        }
    });

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/crm/properties?search=Gue')->assertOk()->assertJsonPath('data.0.id', 7);

    $this->actingAs($this->amina)->postJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/property-card", ['property_id' => 7])
        ->assertCreated()->assertJsonCount(2, 'data');

    expect($this->fake->mediaSent)->toHaveCount(2)
        ->and($this->fake->mediaSent[0]['caption'])->toContain('Appartement Gueliz')->toContain('1 200 000 DH')->toContain('https://khadmatona.com/properties/7')
        ->and($this->fake->mediaSent[1]['caption'])->toBeNull()
        ->and($this->conversation->fresh()->property_id)->toBe(7);

    $this->actingAs($this->amina)->getJson("/api/v1/whatsapp/conversations/{$this->conversation->id}")
        ->assertJsonPath('data.property_title', 'Appartement Gueliz');
});

test('admins are alerted once when a customer waits more than 15 minutes', function () {
    Notification::fake();
    $this->conversation->forceFill(['last_inbound_at' => now()->subMinutes(5), 'last_message_at' => now()->subMinutes(5)])->save();

    $this->artisan('whatsapp:alert-unanswered')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travel(11)->minutes();
    $this->artisan('whatsapp:alert-unanswered')->assertSuccessful();
    $this->artisan('whatsapp:alert-unanswered')->assertSuccessful();
    Notification::assertSentToTimes($this->admin, WhatsAppUnanswered::class, 1);
    Notification::assertNotSentTo($this->amina, WhatsAppUnanswered::class);
});

test('team stats give each commercial her first reply time, and the export is admin only', function () {
    $start = now()->subHour();
    Message::factory()->create(['conversation_id' => $this->conversation->id, 'occurred_at' => $start]);
    Message::factory()->outbound()->create(['conversation_id' => $this->conversation->id, 'occurred_at' => $start->copy()->addMinutes(6)]);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/crm/team')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/crm/team')
        ->assertOk()
        ->assertJsonPath('data.agents.0.name', 'Amina')
        ->assertJsonPath('data.agents.0.avg_first_reply_minutes', 6)
        ->assertJsonPath('data.agents.0.replied_within_15', 100);

    $this->actingAs($this->amina)->get('/api/v1/whatsapp/crm/export')->assertForbidden();
    $csv = $this->actingAs($this->admin)->get('/api/v1/whatsapp/crm/export')->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain('Yassine B.')->toContain('Amina')->toContain('Nouveau message');
});
