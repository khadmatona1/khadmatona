<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(\App\Core\Permissions\Database\Seeders\PermissionSeeder::class);
    Role::findOrCreate('SeniorCommercial');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->agent = User::factory()->create();
    $this->agent->assignRole('SeniorCommercial');
});

test('a collaborator cannot reach social publishing until the Admin grants it per user', function () {
    $this->actingAs($this->agent)->getJson('/api/v1/social/settings')->assertForbidden();
    $this->actingAs($this->agent)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.can_publish_social', false);

    $this->actingAs($this->admin)->putJson("/api/v1/users/{$this->agent->id}", [
        'name' => $this->agent->name,
        'email' => $this->agent->email,
        'role' => 'SeniorCommercial',
        'can_publish_social' => true,
    ])->assertOk()->assertJsonPath('data.can_publish_social', true)->assertJsonPath('data.roles.0', 'SeniorCommercial');

    $agent = $this->agent->fresh();
    $this->actingAs($agent)->getJson('/api/v1/social/settings')->assertOk();
    $this->actingAs($agent)->getJson('/api/v1/auth/me')->assertJsonPath('data.can_publish_social', true);
    // Settings and the Meta connection stay Admin-only.
    $this->actingAs($agent)->putJson('/api/v1/social/settings', ['default_mode' => 'manual'])->assertForbidden();
    $this->actingAs($agent)->deleteJson('/api/v1/social/connection')->assertForbidden();

    $this->actingAs($this->admin)->putJson("/api/v1/users/{$agent->id}", [
        'name' => $agent->name, 'email' => $agent->email, 'role' => 'SeniorCommercial', 'can_publish_social' => false,
    ])->assertOk()->assertJsonPath('data.can_publish_social', false);
    $this->actingAs($agent->fresh())->getJson('/api/v1/social/settings')->assertForbidden();
});
