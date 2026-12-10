<?php

use App\Models\User;
use App\Modules\Contract\Domain\Models\Contract;
use App\Modules\Contract\Domain\Models\ContractSigner;
use App\Modules\Property\Domain\Models\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

const SIGNATURE_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
    foreach (['Admin', 'Manager', 'Commercial', 'SeniorCommercial'] as $role) {
        Role::findOrCreate($role);
    }
    Storage::fake('local');
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->khadija = tap(User::factory()->create(['name' => 'Khadija']))->assignRole('Commercial');
    $this->amina = tap(User::factory()->create(['name' => 'Amina']))->assignRole('Commercial');
    $this->property = Property::factory()->create(['commercial_id' => $this->khadija->id]);
    $this->bail = fn (User $who, array $data = []) => $this->actingAs($who)->postJson('/api/v1/contracts', [
        'template' => 'bail', 'language' => 'bi', 'property_id' => $this->property->id,
        'data' => array_merge(['p1_nom' => 'Mohamed El Amrani', 'p2_nom' => 'Sara Benjelloun', 'p2_tel' => '0670118239', 'loyer' => '7 500', 'date_debut' => '2026-12-01', 'duree_mois' => '12', 'jour_paiement' => '5'], $data),
    ]);
});

test('a commercial creates a contract with a reference, derived dates and only sees her own', function () {
    $id = ($this->bail)($this->khadija)->assertCreated()
        ->assertJsonPath('data.reference', fn ($r) => str_starts_with($r, 'KH-CTR-2026-'))
        ->assertJsonPath('data.ends_on', '2027-11-30')
        ->assertJsonPath('data.amount_cents', 750000)
        ->assertJsonPath('data.status', 'draft')->json('data.id');

    $this->actingAs($this->amina)->getJson('/api/v1/contracts/'.$id)->assertForbidden();
    expect($this->actingAs($this->amina)->getJson('/api/v1/contracts')->json('data'))->toHaveCount(0);
    expect($this->actingAs($this->admin)->getJson('/api/v1/contracts')->json('data'))->toHaveCount(1);
    $this->actingAs($this->khadija)->postJson("/api/v1/contracts/$id/printed")->assertOk()->assertJsonPath('data.status', 'printed');
});

test('remote signing: both parties sign by link, the contract becomes signed and the QR check works', function () {
    $contract = Contract::find(($this->bail)($this->khadija)->json('data.id'));
    $tenant = $this->actingAs($this->khadija)->postJson("/api/v1/contracts/{$contract->id}/send", ['slot' => 'p2', 'channel' => 'whatsapp'])
        ->assertOk()->assertJsonPath('data.phone', '0670118239')->assertJsonPath('data.contract.status', 'pending')->json('data.url');
    $owner = $this->actingAs($this->khadija)->postJson("/api/v1/contracts/{$contract->id}/send", ['slot' => 'p1', 'channel' => 'instagram'])->json('data.url');
    $tenantToken = basename($tenant);

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/public/contracts/sign/'.$tenantToken)->assertOk()->assertJsonPath('data.data.p2_nom', 'Sara Benjelloun')->assertJsonPath('data.signer.slot', 'p2');
    expect(ContractSigner::where('slot', 'p2')->value('open_count'))->toBe(1);

    $sign = fn (string $token) => $this->post('/api/v1/public/contracts/sign/'.$token, [
        'signature' => SIGNATURE_PNG, 'identity_front' => UploadedFile::fake()->image('cin.jpg'), 'accept_terms' => '1',
    ], ['Accept' => 'application/json']);
    $sign($tenantToken)->assertOk()->assertJsonPath('data.signer.signed_at', fn ($v) => $v !== null);
    expect($contract->fresh()->status)->toBe('pending');
    $sign(basename($owner))->assertOk();
    expect($contract->fresh())->status->toBe('signed')->signed_via->toBe('online');

    $this->getJson('/api/v1/public/contracts/verify/'.$contract->verification_code)->assertOk()
        ->assertJsonPath('data.status', 'signed')->assertJsonPath('data.parties.1.name', 'Sara B.');
    $this->getJson('/api/v1/public/contracts/verify/NOTACODE1')->assertNotFound();
});

test('a signed fee acknowledgement books the agency fee in Finance once', function () {
    $id = $this->actingAs($this->khadija)->postJson('/api/v1/contracts', [
        'template' => 'honoraires', 'property_id' => $this->property->id,
        'data' => ['p1_nom' => 'Julien Martin', 'prix' => '4 800 000', 'commission' => '2,5'],
    ])->assertCreated()->assertJsonPath('data.amount_cents', 12000000)->json('data.id');

    $this->actingAs($this->khadija)->post("/api/v1/contracts/$id/scan", ['file' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.status', 'signed')->assertJsonPath('data.signed_via', 'paper');
    $this->actingAs($this->khadija)->post("/api/v1/contracts/$id/scan", ['file' => UploadedFile::fake()->create('scan2.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();

    $entries = DB::table('financial_entries')->get();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]->kind)->toBe('fee')
        ->and((int) $entries[0]->amount_cents)->toBe(12000000)
        ->and((int) $entries[0]->commercial_id)->toBe($this->khadija->id);
    $this->actingAs($this->admin)->getJson('/api/v1/contracts/stats?month=2026-12')->assertOk()
        ->assertJsonPath('data.total', 1)->assertJsonPath('data.fees_cents', 12000000);
});

test('alerts: unpaid rent, lease ending, unsigned link; the daily command notifies once', function () {
    $id = ($this->bail)($this->khadija, ['date_debut' => '2026-01-15', 'duree_mois' => '12'])->json('data.id');
    $this->actingAs($this->khadija)->postJson("/api/v1/contracts/$id/printed")->assertOk();
    $this->actingAs($this->khadija)->postJson("/api/v1/contracts/$id/send", ['slot' => 'p2', 'channel' => 'sms'])->assertOk();
    $this->travel(3)->days();

    $kinds = collect($this->actingAs($this->khadija)->getJson('/api/v1/contracts/alerts')->assertOk()->json('data'))->pluck('kind');
    expect($kinds)->toContain('Signature pas faite')->toContain('Fin de bail dans 32 j');
    expect($this->actingAs($this->amina)->getJson('/api/v1/contracts/alerts')->json('data'))->toBe([]);

    // A rent receipt for this month clears the "unpaid" alert of a signed lease.
    Contract::find($id)->update(['status' => 'signed']);
    expect(collect($this->actingAs($this->khadija)->getJson('/api/v1/contracts/alerts')->json('data'))->pluck('kind'))->toContain('Loyer non encaissé');
    $this->actingAs($this->khadija)->postJson('/api/v1/contracts', ['template' => 'quittance', 'property_id' => $this->property->id, 'data' => ['loyer' => '7500']])->assertCreated();
    expect(collect($this->actingAs($this->khadija)->getJson('/api/v1/contracts/alerts')->json('data'))->pluck('kind'))->not->toContain('Loyer non encaissé');

    $this->artisan('contracts:notify-alerts')->assertSuccessful();
    $count = DB::table('notifications')->count();
    expect($count)->toBeGreaterThan(0);
    $this->artisan('contracts:notify-alerts')->assertSuccessful();
    expect(DB::table('notifications')->count())->toBe($count);
});

test('property file: documents upload, expected checklist, settings by admin only', function () {
    ($this->bail)($this->khadija)->assertCreated();
    $this->actingAs($this->khadija)->post("/api/v1/contracts/dossiers/{$this->property->id}/documents", [
        'label' => 'CIN du locataire', 'category' => 'client', 'file' => UploadedFile::fake()->image('cin.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();
    $this->actingAs($this->amina)->getJson("/api/v1/contracts/dossiers/{$this->property->id}")->assertForbidden();

    $file = $this->actingAs($this->khadija)->getJson("/api/v1/contracts/dossiers/{$this->property->id}")->assertOk()
        ->assertJsonPath('data.kind', 'location')->assertJsonCount(1, 'data.documents')->json('data.expected');
    expect(collect($file)->firstWhere('label', 'CIN du locataire')['received'])->toBeTrue();
    expect($this->actingAs($this->khadija)->getJson('/api/v1/contracts/dossiers')->json('data.0.documents'))->toBe(1);

    $this->actingAs($this->khadija)->putJson('/api/v1/contracts/settings', ['rc' => '123'])->assertForbidden();
    $this->actingAs($this->admin)->putJson('/api/v1/contracts/settings', ['rc' => '123456', 'ice' => '0011'])->assertOk()->assertJsonPath('data.rc', '123456');
    $this->actingAs($this->khadija)->getJson('/api/v1/contracts/options')->assertOk()->assertJsonPath('data.settings.ice', '0011');
});
