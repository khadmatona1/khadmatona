<?php

use App\Core\Notification\Notifications\SystemAlert;
use App\Models\User;
use App\Modules\Contract\Domain\Models\ContractSetting;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\Rental\Domain\Models\BookingRequest;
use App\Modules\Rental\Domain\Models\ManagedProperty;
use App\Modules\Rental\Domain\Models\Reservation;
use App\Modules\Rental\Domain\Models\StayContract;
use App\Modules\Rental\Notifications\StayContractReady;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeWhatsAppGateway;

const STAY_SIGNATURE = "\x89PNG\r\n\x1a\ncontract-signature";

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 9, 29)->setTime(12, 0));
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->property = Property::factory()->create(['approval_status' => 'approved', 'status' => 'disponible']);
    $this->managed = ManagedProperty::create(['property_id' => $this->property->id, 'commission_rate_bp' => 2000]);
    ContractSetting::updateOrCreate(['key' => 'stay_identity'], ['value' => '1']);
    Notification::fake();
    Storage::fake('local');
    $this->whatsapp = new FakeWhatsAppGateway;
    $this->app->instance(WhatsAppGateway::class, $this->whatsapp);
});

afterEach(function () {
    $this->travelBack();
});

function bookOnline(array $overrides = []): BookingRequest
{
    test()->postJson('/api/v1/rental/booking-requests', [
        'property_id' => test()->property->id,
        'request_key' => (string) Str::uuid(),
        'guest_name' => 'Contract Guest',
        'guest_phone' => '+212612345678',
        'guest_email' => 'contract@example.test',
        'guests_count' => 3,
        'check_in_date' => '2026-12-10',
        'check_out_date' => '2026-12-13',
        'consent' => true,
        ...$overrides,
    ])->assertCreated();
    $booking = BookingRequest::latest('id')->firstOrFail();
    test()->actingAs(test()->admin)
        ->patchJson('/api/v1/rental/booking-requests/'.$booking->id.'/confirm', ['total_amount' => '1500.50'])
        ->assertOk();

    return $booking->refresh();
}

function enterStay(array $overrides = []): Reservation
{
    $id = test()->actingAs(test()->admin)->postJson('/api/v1/rental/reservations', [
        'rental_property_id' => test()->managed->id, 'guest_name' => 'John Smith', 'guest_phone' => '+447911123456',
        'guests_count' => 1, 'channel' => 'booking', 'check_in_date' => '2026-10-10', 'check_out_date' => '2026-10-12', 'total_amount' => 1000,
        ...$overrides,
    ])->assertCreated()->json('data.id');

    return Reservation::findOrFail($id);
}

function signingData(array $overrides = []): array
{
    return [
        'full_name' => 'Contract Guest', 'sex' => 'F', 'nationality' => 'Marocaine', 'residence_country' => 'Maroc',
        'document_type' => 'cin', 'identity_number' => 'AB123456', 'birth_date' => '1990-05-04', 'birth_place' => 'Fès',
        'address' => 'Marrakech, Maroc', 'children_count' => 1,
        'occupants' => [[
            'full_name' => 'Second Guest', 'sex' => 'M', 'nationality' => 'Marocaine', 'residence_country' => 'Maroc',
            'birth_date' => '1988-01-02', 'document_type' => 'passport', 'identity_number' => 'XY98765',
        ]],
        'estimated_arrival_time' => '18:30',
        'identity_document' => UploadedFile::fake()->image('identity.jpg'),
        'signature' => 'data:image/png;base64,'.base64_encode(STAY_SIGNATURE),
        'accept_terms' => '1', 'accept_privacy' => '1',
        ...$overrides,
    ];
}

function signStay(StayContract $contract, array $overrides = [])
{
    return test()->post('/api/v1/rental/stay-contracts/'.$contract->access_token.'/sign', signingData($overrides), ['Accept' => 'application/json', 'Accept-Language' => 'fr', 'X-Forwarded-For' => '196.200.1.2, 10.0.1.4']);
}

test('confirmation creates a secure contract and emails its link once', function () {
    $booking = bookOnline();
    $contract = StayContract::firstOrFail();

    expect($contract->access_token)->toHaveLength(64)
        ->and($contract->access_token_hash)->toBe(hash('sha256', $contract->access_token))
        ->and($contract->signed_at)->toBeNull()
        ->and($contract->email_sent_at)->not->toBeNull();
    Notification::assertSentOnDemand(StayContractReady::class);

    $this->patchJson('/api/v1/rental/booking-requests/'.$booking->id.'/confirm', ['total_amount' => '1500.50'])->assertOk();
    expect(StayContract::count())->toBe(1);
    Notification::assertSentOnDemandTimes(StayContractReady::class, 1);
});

test('the link goes out on WhatsApp when the guest wrote in the last 24 hours', function () {
    Conversation::factory()->create(['wa_id' => '212612345678', 'business_phone_number_id' => '111222333', 'last_inbound_at' => now()->subHour()]);
    bookOnline();
    $contract = StayContract::firstOrFail();

    expect($this->whatsapp->texts)->toHaveCount(1)
        ->and($this->whatsapp->texts[0]['to'])->toBe('212612345678')
        ->and($this->whatsapp->texts[0]['body'])->toContain($contract->url())->toContain('مرحباً')->toContain('Bonjour')
        ->and($contract->whatsapp_status)->toBe('sent');
});

test('a guest who has not written gets the approved template, or nothing until there is one', function () {
    enterStay();
    expect($this->whatsapp->templates)->toBeEmpty()
        ->and(StayContract::first()->whatsapp_status)->toBe('window_closed')
        ->and(Conversation::count())->toBe(0);

    config(['services.whatsapp.stay_contract_template' => 'stay_contract_link']);
    enterStay(['check_in_date' => '2026-11-10', 'check_out_date' => '2026-11-12']);
    $contract = StayContract::latest('id')->first();
    expect($this->whatsapp->templates)->toHaveCount(1)
        ->and($this->whatsapp->templates[0]['name'])->toBe('stay_contract_link')
        ->and($this->whatsapp->templates[0]['params'][3])->toBe($contract->url())
        ->and($contract->whatsapp_status)->toBe('sent');
});

test('guest opens signs and revisits the generated contract', function () {
    bookOnline();
    $contract = StayContract::firstOrFail();
    $url = '/api/v1/rental/stay-contracts/'.$contract->access_token;

    // Longer than a month after the confirmation: the link lasts until the stay ends.
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(12, 0));
    $response = $this->getJson($url, ['Accept-Language' => 'fr'])->assertOk()
        ->assertJsonPath('data.status', 'pending_signature')
        ->assertJsonPath('data.guest.email', 'contract@example.test')
        ->assertJsonPath('data.stay.total_amount', 1500.5)
        ->assertJsonCount(10, 'data.terms');
    expect($response->json('data.terms.1.body'))->toContain('10/12/2026')->not->toContain(':')
        ->and($response->json('data.terms.2.body'))->toContain("1\u{00A0}500,50 MAD")
        ->and($response->json('data.privacy'))->toContain('loi 09-08')->toContain('12 mois')->not->toContain('CNDP')
        ->and($contract->refresh()->opened_at)->not->toBeNull();

    signStay($contract)->assertOk()->assertJsonPath('data.status', 'signed');

    $contract->refresh();
    expect($contract->contract_snapshot['client']['identity_number'])->toBe('AB123456')
        ->and($contract->contract_snapshot['terms'])->toHaveCount(10)
        ->and($contract->occupants[0]['full_name'])->toBe('Second Guest')
        ->and($contract->signed_ip)->toBe('196.200.1.2');
    Notification::assertSentTo($this->admin, SystemAlert::class, fn ($n) => str_contains($n->toArray($this->admin)['title'], 'Contrat de séjour signé'));

    // Encrypted on disk, readable in the page.
    Storage::disk('local')->assertExists($contract->identity_document_path);
    expect(Storage::disk('local')->get($contract->signature_path))->not->toContain('contract-signature');
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.contract.identity_number', 'AB123456')
        ->assertJsonPath('data.contract.signature', 'data:image/png;base64,'.base64_encode(STAY_SIGNATURE));

    // The guest's identity never reaches the activity log.
    expect(DB::table('activity_log')->get()->toJson())->not->toContain('AB123456');
});

test('signing needs an adult, an ID copy, both consents and no undeclared guest', function () {
    bookOnline();
    $contract = StayContract::firstOrFail();
    $occupant = signingData()['occupants'][0];

    signStay($contract, ['birth_date' => '2015-01-01'])->assertUnprocessable()->assertJsonValidationErrors('birth_date');
    signStay($contract, ['identity_document' => null])->assertUnprocessable()->assertJsonValidationErrors('identity_document');
    signStay($contract, ['accept_privacy' => '0'])->assertUnprocessable()->assertJsonValidationErrors('accept_privacy');
    signStay($contract, ['occupants' => [$occupant, $occupant]])->assertUnprocessable()->assertJsonValidationErrors('occupants');
    signStay($contract, ['occupants' => [['full_name' => 'No ID']]])->assertUnprocessable()->assertJsonValidationErrors('occupants.0.identity_number');
    expect($contract->refresh()->signed_at)->toBeNull();
});

test('contract links do not expose records for a wrong token or a cancelled or finished stay', function () {
    $this->getJson('/api/v1/rental/stay-contracts/'.Str::random(64))->assertNotFound();

    $stay = enterStay();
    $url = '/api/v1/rental/stay-contracts/'.StayContract::firstOrFail()->access_token;
    $this->travelTo(now()->setDate(2026, 10, 13)->setTime(12, 0));
    $this->getJson($url)->assertGone();
    $this->travelTo(now()->setDate(2026, 10, 1)->setTime(12, 0));
    $this->getJson($url)->assertOk();
    $this->patchJson("/api/v1/rental/reservations/{$stay->id}/cancel")->assertOk();
    $this->getJson($url)->assertGone();
});

test('an Airbnb stay only asks for the legal guest form and is never messaged outside Airbnb', function () {
    config(['services.whatsapp.stay_contract_template' => 'stay_contract_link']);
    $stay = enterStay(['channel' => 'airbnb', 'guest_email' => 'guest@example.test']);
    $contract = StayContract::firstOrFail();

    expect($contract->kind)->toBe('registration')->and($this->whatsapp->templates)->toBeEmpty();
    Notification::assertNothingSent();
    $this->postJson("/api/v1/rental/reservations/{$stay->id}/contract/send")->assertUnprocessable();
    $this->getJson("/api/v1/rental/reservations/{$stay->id}/contract")->assertOk()
        ->assertJsonPath('data.whatsapp_url', null)->assertJsonPath('data.url', $contract->url());

    $this->getJson('/api/v1/rental/stay-contracts/'.$contract->access_token)->assertOk()
        ->assertJsonPath('data.stay.total_amount', null)->assertJsonPath('data.terms', []);
    signStay($contract, ['children_count' => 0, 'occupants' => []])->assertUnprocessable()->assertJsonValidationErrors('identity_document');
    signStay($contract, ['children_count' => 0, 'occupants' => [], 'identity_document' => null])->assertOk();
    expect($contract->refresh()->identity_document_path)->toBeNull();
});

test('a past stay entered for the accounts sends nothing', function () {
    enterStay(['check_in_date' => '2026-09-10', 'check_out_date' => '2026-09-12', 'guest_email' => 'old@example.test']);
    expect(StayContract::count())->toBe(0);
    Notification::assertNothingSent();
});

test('the team sees the link, resends it and opens the signed ID, each on their own properties', function () {
    $stay = enterStay();
    $contract = StayContract::firstOrFail();
    $base = "/api/v1/rental/reservations/{$stay->id}/contract";

    $data = $this->getJson($base)->assertOk()->assertJsonPath('data.can_send', true)->json('data');
    expect($data['url'])->toBe($contract->url())
        ->and($data['whatsapp_url'])->toStartWith('https://wa.me/447911123456?text=')
        ->and($data['message'])->toStartWith('Hello John Smith');
    $this->postJson($base.'/send')->assertOk()->assertJsonPath('data.whatsapp_status', 'window_closed');
    $this->getJson('/api/v1/rental/reservations')->assertOk()->assertJsonPath('data.0.contract.status', 'pending_signature');

    signStay($contract, ['children_count' => 0, 'occupants' => []])->assertOk();
    $this->getJson($base)->assertJsonPath('data.files', ['identity-front'])->assertJsonPath('data.outdated', false);
    $this->get($base.'/files/identity-front')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(DB::table('activity_log')->where('event', 'identity_viewed')->count())->toBe(1);

    // Dates moved after the signature: flagged, and the signed text stays as signed.
    $stay->update(['check_out_date' => '2026-10-14']);
    $this->getJson($base)->assertJsonPath('data.outdated', true)->assertJsonPath('data.stay.check_out_date', '2026-10-12');

    $other = tap(User::factory()->create())->assignRole('Commercial');
    $this->actingAs($other)->getJson($base)->assertNotFound();
    $this->actingAs($other)->get($base.'/files/identity-front')->assertNotFound();
});

test('daily run reminds guests about to arrive once and deletes ID copies after a year', function () {
    enterStay(['guest_email' => 'john@example.test']);
    $contract = StayContract::firstOrFail();
    Notification::assertSentOnDemandTimes(StayContractReady::class, 1);

    $this->artisan('rental:maintain-stay-contracts')->assertSuccessful();
    Notification::assertSentOnDemandTimes(StayContractReady::class, 1);

    $this->travelTo(now()->setDate(2026, 10, 9)->setTime(10, 0));
    $this->artisan('rental:maintain-stay-contracts')->assertSuccessful();
    $this->artisan('rental:maintain-stay-contracts')->assertSuccessful();
    Notification::assertSentOnDemandTimes(StayContractReady::class, 2);
    Notification::assertSentToTimes($this->admin, SystemAlert::class, 1);

    signStay($contract, ['children_count' => 0, 'occupants' => []])->assertOk();
    $path = $contract->refresh()->identity_document_path;
    $this->travelTo(now()->setDate(2027, 10, 1));
    $this->artisan('rental:maintain-stay-contracts')->assertSuccessful();
    Storage::disk('local')->assertExists($path);
    $this->travelTo(now()->setDate(2027, 10, 20));
    $this->artisan('rental:maintain-stay-contracts')->assertSuccessful();
    Storage::disk('local')->assertMissing($path);
    expect($contract->refresh()->identity_purged_at)->not->toBeNull()->and($contract->signature_path)->not->toBeNull();
});

test('the CNDP number typed in the agency settings appears in the privacy notice', function () {
    ContractSetting::updateOrCreate(['key' => 'cndp'], ['value' => 'A-RH-1/2027']);
    enterStay();
    $url = '/api/v1/rental/stay-contracts/'.StayContract::firstOrFail()->access_token;
    expect($this->getJson($url, ['Accept-Language' => 'fr'])->json('data.privacy'))->toContain('A-RH-1/2027');
});

test('until the CNDP authorises it, no ID number or copy is asked, accepted or stored', function () {
    ContractSetting::where('key', 'stay_identity')->delete();
    bookOnline();
    $contract = StayContract::firstOrFail();
    $url = '/api/v1/rental/stay-contracts/'.$contract->access_token;
    $data = $this->getJson($url, ['Accept-Language' => 'fr'])->assertOk()->assertJsonPath('data.asks_identity', false)->json('data');
    expect($data['privacy'])->toContain('à votre arrivée')->not->toContain('chiffrée')
        ->and($data['agency'])->not->toHaveKeys(['asks_identity', 'stamp']);

    signStay($contract)->assertUnprocessable()
        ->assertJsonValidationErrors(['document_type', 'identity_number', 'identity_document', 'occupants.0.document_type', 'occupants.0.identity_number']);

    $form = signingData();
    unset($form['document_type'], $form['identity_number'], $form['identity_document'], $form['occupants'][0]['document_type'], $form['occupants'][0]['identity_number']);
    $this->post($url.'/sign', $form, ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('data.contract.identity_number', null)->assertJsonPath('data.contract.occupants.0.full_name', 'Second Guest');
    expect($contract->refresh()->identity_number)->toBeNull()->and($contract->identity_document_path)->toBeNull();
});
