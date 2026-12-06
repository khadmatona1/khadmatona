<?php

use App\Models\User;
use App\Modules\Contact\Domain\Models\Contact;
use App\Modules\Property\Domain\Models\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['Admin', 'Manager', 'Commercial', 'SeniorCommercial', 'Owner'] as $role) {
        Role::findOrCreate($role);
    }
    $this->admin = tap(User::factory()->create(['name' => 'Abdelwahad']))->assignRole('Admin');
    $this->khadija = tap(User::factory()->create(['name' => 'Khadija']))->assignRole('Commercial');
    $this->ayoub = tap(User::factory()->create(['name' => 'Ayoub']))->assignRole('Commercial');
    $this->category = fn (string $slug) => DB::table('finance_expense_categories')->where('slug', $slug)->value('id');
    $this->expense = fn (User $actor, array $overrides = []) => $this->actingAs($actor)->postJson('/api/v1/finance/expenses', array_merge([
        'scope' => 'general', 'category_id' => ($this->category)('transport'), 'paid_by' => $actor->id, 'paid_on' => '2026-12-05',
        'label' => 'Taxi', 'amount' => 100, 'payment_method' => 'cash', 'funding_source' => 'advance', 'charged_to' => 'agency',
    ], $overrides));
    $this->advance = fn (array $overrides = []) => $this->actingAs($this->admin)->postJson('/api/v1/finance/advances', array_merge([
        'type' => 'advance', 'user_id' => $this->khadija->id, 'amount' => 1000, 'occurred_on' => '2026-12-05',
    ], $overrides));
    $this->period = '?from=2026-12-01&to=2026-12-31';
});

test('default categories are seeded and only admins add new ones', function () {
    expect(DB::table('finance_expense_categories')->count())->toBe(17);
    $this->actingAs($this->khadija)->postJson('/api/v1/finance/categories', ['name' => 'Jardinage'])->assertStatus(403);
    $this->actingAs($this->admin)->postJson('/api/v1/finance/categories', ['name' => 'Jardinage'])->assertStatus(201)->assertJsonPath('data.slug', 'jardinage');
    $this->actingAs($this->admin)->postJson('/api/v1/finance/categories', ['name' => 'Jardinage'])->assertStatus(422);
});

test('an advance is not an expense: Abdelwahad hands 1000 to Khadija who spends 500', function () {
    ($this->advance)(['user_id' => $this->admin->id, 'amount' => 8000, 'occurred_on' => '2026-12-01'])->assertStatus(201)->assertJsonPath('data.reference', fn ($r) => str_starts_with($r, 'AV-2026-'));
    ($this->advance)(['counterparty_id' => $this->admin->id])->assertStatus(201);
    ($this->expense)($this->khadija, ['amount' => 500, 'label' => 'Ménage APT'])->assertStatus(201)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.reference', fn ($r) => str_starts_with($r, 'DEP-2026-'));

    $balances = collect($this->actingAs($this->admin)->getJson('/api/v1/finance/collaborators'.$this->period)->assertOk()->json('data'))->keyBy('name');
    expect($balances['Khadija'])->toMatchArray(['advances_received' => 100000, 'spent_from_advances' => 50000, 'available' => 50000, 'consumed_percent' => 50, 'to_reimburse' => 0])
        ->and($balances['Abdelwahad'])->toMatchArray(['advances_received' => 800000, 'advances_given' => 100000, 'available' => 700000])
        ->and($balances['Ayoub'])->toMatchArray(['advances_received' => 0, 'consumed_percent' => null]);

    $kpis = $this->actingAs($this->admin)->getJson('/api/v1/finance/overview'.$this->period)->assertOk()->json('data.kpis');
    // Only money leaving the agency counts as distributed; only the 500 spent is an expense.
    expect($kpis)->toMatchArray(['advances_distributed' => 800000, 'expenses_total' => 50000, 'collaborators_available' => 750000, 'pending_expenses' => 1]);
});

test('overruns and personal funds become reimbursements due, and reimbursing clears them', function () {
    ($this->advance)(['amount' => 1500]);
    ($this->expense)($this->khadija, ['amount' => 1800]);
    ($this->expense)($this->khadija, ['amount' => 800, 'funding_source' => 'personal']);

    $row = fn () => collect($this->actingAs($this->admin)->getJson('/api/v1/finance/collaborators'.$this->period)->json('data'))->firstWhere('name', 'Khadija');
    expect($row())->toMatchArray(['available' => -30000, 'overrun' => true, 'to_reimburse' => 110000]);

    ($this->advance)(['type' => 'reimbursement', 'amount' => 1100])->assertStatus(201);
    expect($row())->toMatchArray(['available' => 0, 'to_reimburse' => 0]);
});

test('collaborators see and edit only their own operations; managers validate', function () {
    $mine = ($this->expense)($this->khadija)->json('data.id');
    $other = ($this->expense)($this->ayoub)->json('data.id');
    // paid_by is forced to the collaborator themselves.
    ($this->expense)($this->khadija, ['paid_by' => $this->ayoub->id])->assertJsonPath('data.paid_by', $this->khadija->id);

    $ids = collect($this->actingAs($this->khadija)->getJson('/api/v1/finance/expenses')->assertOk()->json('data.items'))->pluck('id');
    expect($ids)->toContain($mine)->not->toContain($other);
    $this->actingAs($this->khadija)->getJson("/api/v1/finance/expenses/{$other}")->assertNotFound();
    $this->actingAs($this->khadija)->getJson('/api/v1/finance/overview'.$this->period)->assertForbidden();
    $this->actingAs($this->khadija)->getJson("/api/v1/finance/collaborators/{$this->ayoub->id}".$this->period)->assertForbidden();
    $this->actingAs($this->khadija)->patchJson("/api/v1/finance/expenses/{$mine}/status", ['status' => 'validated'])->assertForbidden();

    $manager = tap(User::factory()->create())->assignRole('Manager');
    $this->actingAs($manager)->patchJson("/api/v1/finance/expenses/{$mine}/status", ['status' => 'validated'])->assertOk()->assertJsonPath('data.status', 'validated');
    // Once validated, the collaborator can no longer change it.
    $this->actingAs($this->khadija)->putJson("/api/v1/finance/expenses/{$mine}", ['scope' => 'general', 'category_id' => ($this->category)('transport'), 'paid_by' => $this->khadija->id, 'paid_on' => '2026-12-05', 'label' => 'x', 'amount' => 5, 'payment_method' => 'cash', 'funding_source' => 'advance', 'charged_to' => 'agency'])->assertStatus(422);
    // A rejected expense stops counting everywhere.
    $this->actingAs($manager)->patchJson("/api/v1/finance/expenses/{$other}/status", ['status' => 'rejected'])->assertOk();
    expect($this->actingAs($this->admin)->getJson('/api/v1/finance/overview'.$this->period)->json('data.kpis.expenses_total'))->toBe(20000);
});

test('receipts are stored privately and only their owner and managers can download them', function () {
    Storage::fake('local');
    $id = $this->actingAs($this->khadija)->post('/api/v1/finance/expenses', [
        'scope' => 'general', 'category_id' => ($this->category)('transport'), 'paid_by' => $this->khadija->id, 'paid_on' => '2026-12-05',
        'label' => 'Taxi', 'amount' => '100', 'payment_method' => 'cash', 'funding_source' => 'advance', 'charged_to' => 'agency',
        'receipt' => UploadedFile::fake()->create('ticket.pdf', 20, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertStatus(201)->assertJsonPath('data.has_receipt', true)->json('data.id');

    $this->actingAs($this->khadija)->get("/api/v1/finance/expenses/{$id}/receipt")->assertOk();
    $this->actingAs($this->admin)->get("/api/v1/finance/expenses/{$id}/receipt")->assertOk();
    $this->actingAs($this->ayoub)->getJson("/api/v1/finance/expenses/{$id}/receipt")->assertNotFound();
});

test('profitability follows each contract: lease keeps revenue, management earns its contract commission', function () {
    $owner = Contact::factory()->create(['type' => 'landlord', 'name' => 'M. Benali']);
    $lease = Property::factory()->create(['title' => 'Villa Rose', 'owner_contact_id' => $owner->id]);
    $managed = Property::factory()->create(['title' => 'Riad Yasmine', 'owner_contact_id' => $owner->id]);
    $leaseId = $this->actingAs($this->admin)->postJson('/api/v1/rental/properties', ['property_id' => $lease->id, 'contract_type' => 'lease', 'commission_rate' => 0, 'owner_rent' => 5000])
        ->assertStatus(201)->assertJsonPath('data.contract_type', 'lease')->json('data.id');
    $managedId = $this->actingAs($this->admin)->postJson('/api/v1/rental/properties', ['property_id' => $managed->id, 'contract_type' => 'management', 'commission_rate' => 30])->json('data.id');
    $book = fn (int $rental, string $in, string $out) => $this->actingAs($this->admin)->postJson('/api/v1/rental/reservations', [
        'rental_property_id' => $rental, 'guest_name' => 'Guest', 'channel' => 'direct', 'check_in_date' => $in, 'check_out_date' => $out, 'total_amount' => 12000, 'platform_fee' => 0,
    ])->assertStatus(201);
    $book($leaseId, '2026-11-03', '2026-11-10');
    $book($managedId, '2026-11-12', '2026-11-20');

    // Lease (case A): 1500 of charges borne by KHADMATONA.
    ($this->expense)($this->admin, ['scope' => 'property', 'property_id' => $lease->id, 'category_id' => ($this->category)('menage'), 'amount' => 1500, 'paid_on' => '2026-11-15', 'funding_source' => 'agency'])->assertJsonPath('data.contract_type', 'lease');
    // Management (case B): 600 for the agency, 1000 for the owner, 200 for the tenant.
    ($this->expense)($this->admin, ['scope' => 'property', 'property_id' => $managed->id, 'category_id' => ($this->category)('accessoires'), 'amount' => 600, 'paid_on' => '2026-11-15', 'funding_source' => 'agency']);
    ($this->expense)($this->admin, ['scope' => 'property', 'property_id' => $managed->id, 'category_id' => ($this->category)('electricite'), 'amount' => 1000, 'paid_on' => '2026-11-16', 'funding_source' => 'agency', 'charged_to' => 'owner'])
        ->assertJsonPath('data.rebillable', true)->assertJsonPath('data.rebill_status', 'pending');
    ($this->expense)($this->admin, ['scope' => 'property', 'property_id' => $managed->id, 'category_id' => ($this->category)('reparation'), 'amount' => 200, 'paid_on' => '2026-11-17', 'funding_source' => 'agency', 'charged_to' => 'tenant']);

    $rows = collect($this->actingAs($this->admin)->getJson('/api/v1/finance/profitability?from=2026-11-01&to=2026-11-30')->assertOk()->json('data.properties'))->keyBy('title');
    expect($rows['Villa Rose'])->toMatchArray(['case' => 'A', 'revenue' => 1200000, 'agency_revenue' => 1200000, 'agency_charges_total' => 650000, 'profit' => 550000, 'margin' => 45.83, 'owner_due' => 500000])
        ->and($rows['Villa Rose']['agency_charges']['owner_rent'])->toBe(500000)
        ->and($rows['Riad Yasmine'])->toMatchArray(['case' => 'B', 'commission_rate' => 30, 'agency_revenue' => 360000, 'agency_charges_total' => 60000, 'profit' => 300000, 'owner_charges_total' => 100000, 'tenant_rebill' => 20000, 'owner_due' => 740000]);

    $this->actingAs($this->admin)->postJson('/api/v1/finance/owner-payments', ['owner_contact_id' => $owner->id, 'type' => 'payout', 'amount' => 4000, 'paid_on' => '2026-11-28'])->assertStatus(201);
    $statement = $this->actingAs($this->admin)->getJson("/api/v1/finance/owner-statements?from=2026-11-01&to=2026-11-30&owner_contact_id={$owner->id}")->assertOk()->json('data.0');
    // 5000 rent (lease) + 7400 (12000 - 3600 commission - 1000 charges) - 4000 already paid.
    expect($statement)->toMatchArray(['owner_name' => 'M. Benali', 'commission' => 360000, 'owner_charges' => 100000, 'payouts' => 400000, 'net_due' => 840000]);

    // The owner-charged electricity also lands in the Rental owner statement, once.
    $rental = collect($this->actingAs($this->admin)->getJson('/api/v1/rental/statement?month=2026-11')->json('data.properties'))->firstWhere('property_id', $managed->id);
    expect($rental['expenses_owner'])->toEqual(1000);
});

test('the finance module requires a collaborator role', function () {
    $owner = tap(User::factory()->create())->assignRole('Owner');
    $this->actingAs($owner)->getJson('/api/v1/finance/expenses')->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/finance/expenses')->assertUnauthorized();
});
