<?php

use App\Models\User;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    Role::findOrCreate('SeniorCommercial');

    config(['services.whatsapp.access_token' => null, 'services.whatsapp.phone_number_id' => null, 'app.url' => 'https://khadmatona.test']);

    Http::fake([
        'api.ycloud.com/v2/webhookEndpoints*' => Http::response(['id' => 'we_1', 'secret' => 'whsec_test_123'], 200),
        'api.ycloud.com/v2/whatsapp/messages/sendDirectly' => Http::response(['id' => 'yc_1', 'wamid' => 'wamid.OUT1', 'status' => 'sent']),
        '*' => Http::response([], 404),
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->amina = User::factory()->create(['name' => 'Amina']);
    $this->amina->assignRole('SeniorCommercial');
    $this->loubna = User::factory()->create(['name' => 'Loubna']);
    $this->loubna->assignRole('Commercial');
    $this->other = User::factory()->create(['name' => 'Hayat']);
    $this->other->assignRole('Commercial');
});

test('admin shares a number: members are saved, returned, and the owner is never a member', function () {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', [
        'provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456', 'display_phone' => '+212660628693',
        'user_id' => $this->amina->id, 'member_ids' => [$this->loubna->id, $this->amina->id],
    ])->assertCreated()
        ->assertJsonPath('data.member_ids', [$this->loubna->id])
        ->assertJsonPath('data.member_names', ['Loubna'])
        ->json('data.id');

    // Editing without member_ids keeps them; an empty list clears them.
    $this->actingAs($this->admin)->putJson("/api/v1/whatsapp/numbers/{$id}", ['provider' => 'ycloud', 'display_phone' => '+212660628693', 'label' => 'pubs'])
        ->assertOk()->assertJsonPath('data.member_ids', [$this->loubna->id]);
    $this->actingAs($this->admin)->putJson("/api/v1/whatsapp/numbers/{$id}", ['provider' => 'ycloud', 'display_phone' => '+212660628693', 'member_ids' => []])
        ->assertOk()->assertJsonPath('data.member_ids', []);
});

test('both commercials of a shared number see and answer all its conversations; others do not', function () {
    $number = WhatsAppNumber::create(['provider' => 'ycloud', 'api_key' => 'yc-secret-key-123456', 'phone_number_id' => '212660628693', 'display_phone' => '+212660628693', 'user_id' => $this->amina->id]);
    $number->members()->sync([$this->loubna->id]);

    $conversation = Conversation::factory()->create(['business_phone_number_id' => '212660628693', 'assigned_user_id' => $this->amina->id]);
    $elsewhere = Conversation::factory()->create(['business_phone_number_id' => '999999999', 'assigned_user_id' => $this->other->id]);

    expect(Conversation::visibleTo($this->loubna)->pluck('id')->all())->toBe([$conversation->id])
        ->and(Conversation::visibleTo($this->amina)->pluck('id')->all())->toBe([$conversation->id])
        ->and(Conversation::visibleTo($this->other)->pluck('id')->all())->toBe([$elsewhere->id]);

    $this->actingAs($this->loubna)->getJson("/api/v1/whatsapp/conversations/{$conversation->id}")->assertOk();
    $this->actingAs($this->loubna)->postJson("/api/v1/whatsapp/conversations/{$conversation->id}/messages", ['body' => 'Bonjour, Loubna ici'])->assertCreated();

    $this->actingAs($this->other)->getJson("/api/v1/whatsapp/conversations/{$conversation->id}")->assertForbidden();
    $this->actingAs($this->loubna)->getJson("/api/v1/whatsapp/conversations/{$elsewhere->id}")->assertForbidden();
});
