<?php

use App\Models\User;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['Admin', 'Manager', 'Commercial', 'SeniorCommercial', 'Owner', 'MediaBuyer'] as $role) {
        Role::findOrCreate($role);
    }
    $this->admin = tap(User::factory()->create(['name' => 'Admin']))->assignRole('Admin');
    $this->amina = tap(User::factory()->create(['name' => 'Amina']))->assignRole('Commercial');
    $this->loubna = tap(User::factory()->create(['name' => 'Loubna']))->assignRole('Commercial');
    $service = app(ProspectService::class);
    $this->leads = collect(['+212661000001', '+212661000002', '+212661000003'])->map(fn ($phone, $i) => $service->recordLeadAd([
        'id' => "lead{$i}", 'created_time' => now()->subMinutes(10 - $i)->toIso8601String(), 'form_id' => 'form1', 'platform' => 'fb',
        'field_data' => [['name' => 'full_name', 'values' => ["Client {$i}"]], ['name' => 'phone_number', 'values' => [$phone]], ['name' => 'city', 'values' => ['Marrakech']], ['name' => 'شنو_الخدمة_اللي_بغيتي؟', 'values' => ['شرا']]],
    ]));
});

it('keeps the form answers and lists phone + date only', function () {
    expect($this->leads[0]->form_answers)->toHaveCount(4);

    $res = $this->actingAs($this->admin)->getJson('/api/v1/ads/call-leads')->assertOk();
    $res->assertJsonPath('data.counts.new', 3)->assertJsonPath('data.unassigned', 3)->assertJsonPath('data.can_assign', true);
    expect($res->json('data.items.0'))->toMatchArray(['phone' => '+212661000003', 'name' => 'Client 2', 'city' => 'Marrakech', 'platform' => 'facebook'])
        ->and(collect($res->json('data.commercials'))->pluck('name')->all())->toBe(['Amina', 'Loubna']);
});

it('assigns in bulk, notifies the commercial, who only sees her leads', function () {
    $ids = $this->leads->take(2)->pluck('id')->all();
    $this->actingAs($this->admin)->postJson('/api/v1/ads/call-leads/assign', ['ids' => $ids, 'user_id' => $this->amina->id])
        ->assertOk()->assertJsonPath('data.updated', 2);
    expect($this->amina->notifications()->first()->data)->toMatchArray(['type' => 'ads_leads_assigned', 'count' => 2]);

    $this->actingAs($this->amina)->getJson('/api/v1/ads/call-leads')->assertOk()
        ->assertJsonPath('data.counts.all', 2)->assertJsonPath('data.can_assign', false)->assertJsonPath('data.commercials', []);
    $this->actingAs($this->loubna)->getJson('/api/v1/ads/call-leads')->assertJsonPath('data.counts.all', 0);
    $this->actingAs($this->amina)->postJson('/api/v1/ads/call-leads/assign', ['ids' => $ids, 'user_id' => $this->amina->id])->assertForbidden();
    $this->actingAs($this->loubna)->getJson('/api/v1/ads/prospects/'.$ids[0])->assertForbidden();
});

it('records call outcomes with attempts, callback date and reason', function () {
    $lead = $this->leads[0];
    AdProspect::whereKey($lead->id)->update(['assigned_user_id' => $this->amina->id]);

    $this->actingAs($this->amina)->postJson("/api/v1/ads/call-leads/{$lead->id}/outcome", ['outcome' => 'no_answer'])
        ->assertOk()->assertJsonPath('data.status', 'no_answer')->assertJsonPath('data.call_attempts', 1);
    $this->actingAs($this->amina)->postJson("/api/v1/ads/call-leads/{$lead->id}/outcome", ['outcome' => 'callback'])->assertUnprocessable();
    $this->actingAs($this->amina)->postJson("/api/v1/ads/call-leads/{$lead->id}/outcome", ['outcome' => 'callback', 'callback_at' => now()->addDay()->toIso8601String(), 'comment' => 'Après 18h'])
        ->assertOk()->assertJsonPath('data.status', 'callback')->assertJsonPath('data.call_attempts', 2);
    $this->actingAs($this->amina)->getJson('/api/v1/ads/call-leads?tab=callback')->assertJsonPath('data.items.0.id', $lead->id);
    $this->actingAs($this->amina)->postJson("/api/v1/ads/call-leads/{$lead->id}/outcome", ['outcome' => 'disqualified'])->assertUnprocessable();
    $this->actingAs($this->amina)->postJson("/api/v1/ads/call-leads/{$lead->id}/outcome", ['outcome' => 'qualified'])
        ->assertOk()->assertJsonPath('data.status', 'qualified')->assertJsonPath('data.callback_at', null);

    $fresh = $lead->fresh();
    expect($fresh->qualified_at)->not->toBeNull()->and($fresh->qualification['calls'])->toHaveCount(3)->and($fresh->qualification['comment'])->toBe('Après 18h');
    $this->actingAs($this->loubna)->postJson("/api/v1/ads/call-leads/{$lead->id}/outcome", ['outcome' => 'no_answer'])->assertForbidden();
});
