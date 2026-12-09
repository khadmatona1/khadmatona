<?php

use App\Core\Notification\Notifications\WhatsAppCallbackDue;
use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use App\Modules\WhatsApp\Domain\Models\QuickReply;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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

    $this->conversation = Conversation::factory()->create(['assigned_user_id' => $this->amina->id, 'contact_name' => 'Yassine B.']);
});

test('new conversations start as "Nouveau message" and the tabs count per commercial', function () {
    Conversation::factory()->create(['assigned_user_id' => $this->hayat->id]);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/crm/counts')
        ->assertOk()
        ->assertJsonPath('data.counts.nouveau', 1)
        ->assertJsonPath('data.counts.qualifie', 0);

    $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/crm/counts')->assertJsonPath('data.counts.nouveau', 2);
    $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/crm/counts?assigned_user_id='.$this->hayat->id)->assertJsonPath('data.counts.nouveau', 1);

    $this->actingAs($this->amina)->getJson('/api/v1/whatsapp/conversations?filter[crm_status]=nouveau')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.crm_status', 'nouveau');
});

test('a commercial moves her conversation through the pipeline, never someone else\'s', function () {
    $this->actingAs($this->amina)->putJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/crm", ['status' => 'pas_de_reponse_1'])
        ->assertOk()->assertJsonPath('data.crm_status', 'pas_de_reponse_1');

    $this->actingAs($this->hayat)->putJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/crm", ['status' => 'qualifie'])
        ->assertForbidden();

    $this->actingAs($this->amina)->putJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/crm", ['status' => 'n_importe'])
        ->assertStatus(422);

    expect($this->conversation->fresh()->crm_status)->toBe(CrmStatus::PasDeReponse1);
});

test('"Reporté" needs a date and reminds the commercial the day before, once', function () {
    $this->travelTo('2026-12-09 10:00:00');

    $this->actingAs($this->amina)->putJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/crm", ['status' => 'reporte'])
        ->assertStatus(422)->assertJsonValidationErrors('callback_at');

    $this->actingAs($this->amina)->putJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/crm", [
        'status' => 'reporte', 'callback_at' => '2026-12-14T10:00:00Z', 'callback_note' => 'Attend son mari',
    ])->assertOk()
        ->assertJsonPath('data.remind_mode', 'veille')
        ->assertJsonPath('data.callback_note', 'Attend son mari');

    expect($this->conversation->fresh()->remind_at->toIso8601String())->toBe('2026-12-13T10:00:00+00:00');

    Notification::fake();
    $this->artisan('whatsapp:remind-callbacks')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo('2026-12-13 10:00:30');
    $this->artisan('whatsapp:remind-callbacks')->assertSuccessful();
    $this->artisan('whatsapp:remind-callbacks')->assertSuccessful();
    Notification::assertSentToTimes($this->amina, WhatsAppCallbackDue::class, 1);
});

test('reminder modes: same day at 9:00 and one hour before', function () {
    $this->travelTo('2026-12-09 10:00:00');
    $url = "/api/v1/whatsapp/conversations/{$this->conversation->id}/crm";

    $this->actingAs($this->amina)->putJson($url, ['status' => 'reporte', 'callback_at' => '2026-12-14T15:00:00Z', 'remind_mode' => 'jour'])->assertOk();
    expect($this->conversation->fresh()->remind_at->toIso8601String())->toBe('2026-12-14T09:00:00+00:00');

    $this->actingAs($this->amina)->putJson($url, ['status' => 'reporte', 'callback_at' => '2026-12-14T15:00:00Z', 'remind_mode' => 'heure'])->assertOk();
    expect($this->conversation->fresh()->remind_at->toIso8601String())->toBe('2026-12-14T14:00:00+00:00');

    // Leaving "Reporté" clears the callback.
    $this->actingAs($this->amina)->putJson($url, ['status' => 'suivi'])->assertOk()->assertJsonPath('data.callback_at', null);
});

test('qualifying or disqualifying an ad conversation updates its ad prospect', function () {
    $prospect = AdProspect::create([
        'phone' => $this->conversation->phone, 'conversation_id' => $this->conversation->id, 'assigned_user_id' => $this->amina->id,
        'channel' => 'whatsapp', 'platform' => 'whatsapp', 'status' => 'new', 'first_contact_at' => now(),
    ]);
    $url = "/api/v1/whatsapp/conversations/{$this->conversation->id}/crm";

    $this->actingAs($this->amina)->putJson($url, ['status' => 'qualifie'])->assertOk();
    expect($prospect->fresh()->status)->toBe('qualified')->and($prospect->fresh()->qualified_at)->not->toBeNull();

    $this->actingAs($this->amina)->putJson($url, ['status' => 'disqualifie', 'disqualification_reason' => 'budget'])->assertOk();
    expect($prospect->fresh()->status)->toBe('disqualified')->and($prospect->fresh()->disqualification_reason)->toBe('budget');
});

test('étiquettes: shared ones for the team, private ones for their author', function () {
    $this->actingAs($this->amina)->postJson('/api/v1/whatsapp/quick-replies', ['label' => 'Accueil', 'body' => 'Salam {prenom}', 'color' => 'green'])
        ->assertCreated()->assertJsonPath('data.can_edit', true);
    $private = $this->actingAs($this->amina)->postJson('/api/v1/whatsapp/quick-replies', ['label' => 'Perso', 'body' => 'x', 'shared' => false])->json('data.id');

    $this->actingAs($this->amina)->postJson('/api/v1/whatsapp/quick-replies', ['label' => 'Vide'])->assertStatus(422);

    $this->actingAs($this->hayat)->getJson('/api/v1/whatsapp/quick-replies')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.can_edit', false);
    $this->actingAs($this->hayat)->deleteJson("/api/v1/whatsapp/quick-replies/{$private}")->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/quick-replies')->assertJsonCount(2, 'data');
});

test('sending an étiquette sends its text, with the customer\'s first name', function () {
    $reply = QuickReply::create(['label' => 'Accueil', 'body' => 'Salam {prenom}, merci !', 'shared' => true, 'user_id' => $this->admin->id]);

    $this->actingAs($this->amina)->postJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/quick-replies/{$reply->id}")
        ->assertCreated()->assertJsonCount(1, 'data');

    expect($this->fake->texts)->toHaveCount(1)->and($this->fake->texts[0]['body'])->toBe('Salam Yassine, merci !');
});

test('an étiquette with photos sends each photo, the text as the first caption', function () {
    Storage::fake('public');
    Storage::disk('public')->put('whatsapp-media/'.str_repeat('a', 32).'.jpg', 'x');
    Storage::disk('public')->put('whatsapp-media/'.str_repeat('b', 32).'.mp4', 'x');
    config(['filesystems.disks.cloudinary.cloud' => null]);

    $id = $this->actingAs($this->amina)->postJson('/api/v1/whatsapp/quick-replies', [
        'label' => 'Détails du bien', 'body' => 'F3 Founty',
        'media' => [
            ['kind' => 'image', 'source' => 'local', 'ref' => 'whatsapp-media/'.str_repeat('a', 32).'.jpg'],
            ['kind' => 'video', 'source' => 'local', 'ref' => 'whatsapp-media/'.str_repeat('b', 32).'.mp4'],
        ],
    ])->assertCreated()->json('data.id');

    $this->actingAs($this->amina)->postJson("/api/v1/whatsapp/conversations/{$this->conversation->id}/quick-replies/{$id}")
        ->assertCreated()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.type', 'image')
        ->assertJsonPath('data.1.outbound_media.kind', 'video');

    expect($this->fake->mediaSent)->toHaveCount(2)
        ->and($this->fake->mediaSent[0]['caption'])->toBe('F3 Founty')
        ->and($this->fake->mediaSent[1]['caption'])->toBeNull()
        ->and(Message::where('type', 'image')->count())->toBe(1);

    // A forged reference is refused.
    $this->actingAs($this->amina)->postJson('/api/v1/whatsapp/quick-replies', [
        'label' => 'X', 'media' => [['kind' => 'image', 'source' => 'local', 'ref' => '../../.env']],
    ])->assertStatus(422);
});

test('each commercial answers from her own number: inbound threads are assigned, replies go out from it', function () {
    config([
        'services.whatsapp.app_secret' => 'app-secret',
        'services.whatsapp.verify_token' => 'v',
    ]);
    WhatsAppNumber::create(['phone_number_id' => '555000111', 'display_phone' => '+212661000042', 'user_id' => $this->hayat->id]);

    $body = ['object' => 'whatsapp_business_account', 'entry' => [[
        'id' => 'WABA',
        'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '212661000042', 'phone_number_id' => '555000111'],
            'contacts' => [['profile' => ['name' => 'Karim'], 'wa_id' => '212700000001']],
            'messages' => [['from' => '212700000001', 'id' => 'wamid.HAYAT1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Salam']]],
        ]]],
    ]]];
    $json = json_encode($body);
    $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, 'app-secret'),
    ], $json)->assertOk();

    $thread = Conversation::where('wa_id', '212700000001')->firstOrFail();
    expect($thread->business_phone_number_id)->toBe('555000111')
        ->and($thread->assigned_user_id)->toBe($this->hayat->id)
        ->and($thread->crm_status)->toBe(CrmStatus::Nouveau);

    $this->actingAs($this->hayat)->postJson("/api/v1/whatsapp/conversations/{$thread->id}/messages", ['body' => 'Wa3alaykom salam'])->assertCreated();
    expect($this->fake->sentFrom)->toBe('555000111');
});

test('only the admin links numbers to commercials', function () {
    $this->actingAs($this->amina)->postJson('/api/v1/whatsapp/numbers', ['phone_number_id' => '123456789'])->assertForbidden();

    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['phone_number_id' => '123456789', 'user_id' => $this->amina->id, 'display_phone' => '+212 6 61'])
        ->assertCreated()->assertJsonPath('data.user_name', 'Amina');
    $this->actingAs($this->admin)->postJson('/api/v1/whatsapp/numbers', ['phone_number_id' => 'abc'])->assertStatus(422);
    $this->actingAs($this->admin)->getJson('/api/v1/whatsapp/numbers')->assertOk()->assertJsonCount(1, 'data');
});
