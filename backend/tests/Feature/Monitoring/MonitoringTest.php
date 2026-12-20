<?php

use App\Core\Monitoring\AdminAlerter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->dir = storage_path('framework/testing/backups-'.uniqid());
    File::ensureDirectoryExists($this->dir);
    config(['backup.local_path' => $this->dir, 'monitoring.min_free_disk_percent' => 0]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

test('a server error alerts the admins once per hour', function () {
    config(['monitoring.error_alerts' => true]);
    $alerter = app(AdminAlerter::class);

    foreach ([1, 2] as $attempt) {
        $alerter->exception(new RuntimeException('boom'));
    }

    expect($this->admin->notifications()->count())->toBe(1);
    expect($this->admin->notifications()->first()->data['title'])->toBe('Erreur serveur sur le site');
});

test('the health check reports a missing backup and failed jobs', function () {
    DB::table('failed_jobs')->insert(['uuid' => (string) str()->uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

    $this->artisan('system:health')->assertSuccessful();

    expect($this->admin->notifications()->pluck('data')->pluck('title')->all())
        ->toContain('Pas de sauvegarde récente', 'Tâches en arrière-plan en échec');
});

test('the health check stays quiet when everything is fine', function () {
    File::put($this->dir.'/last-success.json', json_encode(['at' => now()->subHours(2)->toIso8601String()]));

    $this->artisan('system:health')->expectsOutput('All good.')->assertSuccessful();

    expect($this->admin->notifications()->count())->toBe(0);
});
