<?php

use App\Models\User;
use App\Modules\Finance\Domain\Models\FinancialEntry;
use App\Modules\Lead\Domain\Models\Lead;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\Visit\Domain\Models\Visit;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Carbon::setTestNow('2026-12-15 12:00:00');
    foreach (['Admin', 'Commercial', 'SeniorCommercial', 'Manager'] as $role) {
        Role::findOrCreate($role);
    }
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->agent = tap(User::factory()->create(['name' => 'Amina']))->assignRole('Commercial');
});

afterEach(fn () => Carbon::setTestNow());

test('the team funnel counts leads, visits and commissions per commercial', function () {
    $property = Property::factory()->create();
    $lead = Lead::create(['type' => 'contact', 'status' => 'closed', 'name' => 'A', 'email' => 'a@example.com', 'commercial_id' => $this->agent->id]);
    Lead::create(['type' => 'contact', 'status' => 'new', 'name' => 'B', 'email' => 'b@example.com']);
    Visit::create(['lead_id' => $lead->id, 'property_id' => $property->id, 'commercial_id' => $this->agent->id, 'scheduled_at' => now(), 'status' => 'completed']);
    FinancialEntry::create(['kind' => 'commission', 'label' => 'Com', 'amount_cents' => 50000, 'occurred_on' => '2026-12-10', 'commercial_id' => $this->agent->id, 'created_by' => $this->admin->id]);

    $response = $this->actingAs($this->admin)->getJson('/api/v1/finance/team-funnel?from=2026-12-01&to=2026-12-31')->assertOk();

    $amina = collect($response->json('data.rows'))->firstWhere('user_id', $this->agent->id);
    expect($amina)->toMatchArray(['name' => 'Amina', 'leads' => 1, 'leads_closed' => 1, 'visits' => 1, 'visits_done' => 1, 'commissions_cents' => 50000]);
    expect(collect($response->json('data.rows'))->firstWhere('user_id', null)['leads'])->toBe(1);
    expect($response->json('data.totals.leads'))->toBe(2);
});

test('commercials cannot see the team funnel', function () {
    $this->actingAs($this->agent)->getJson('/api/v1/finance/team-funnel?from=2026-12-01&to=2026-12-31')->assertForbidden();
});
