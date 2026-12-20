<?php

use App\Core\Backup\Console\RunBackup;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/kh-backup-test-'.uniqid();
    config(['backup.local_path' => $this->dir, 'backup.keep_local' => 2]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

test('a run writes a gzip SQL dump and a files archive, and keeps only the last local runs', function () {
    Storage::disk('local')->put('contracts/test.txt', 'signed');

    foreach (['2026-12-01_030000', '2026-12-02_030000', '2026-12-03_030000'] as $old) {
        File::ensureDirectoryExists($this->dir.'/'.$old);
    }

    $this->artisan('backup:run')->assertSuccessful();

    $runs = collect(File::directories($this->dir))->map(fn ($d) => basename($d))->sort()->values();
    expect($runs)->toHaveCount(2)->and($runs[0])->toBe('2026-12-03_030000');

    $latest = $this->dir.'/'.$runs[1];
    $sql = implode('', gzfile($latest.'/database.sql.gz'));
    expect($sql)->toContain('CREATE TABLE `users`')
        ->toContain('INSERT INTO `migrations`')
        ->and(is_file($latest.'/files.tar.gz'))->toBeTrue()
        ->and(json_decode(File::get($this->dir.'/last-success.json'), true)['offsite'])->toBeFalse();
});

test('the off-site copy is uploaded to the bucket when one is configured', function () {
    Storage::fake('backups');
    config(['backup.remote_disk' => 'backups']);

    $this->artisan('backup:run --no-files')->assertSuccessful();

    $dirs = Storage::disk('backups')->directories();
    expect($dirs)->toHaveCount(1);
    Storage::disk('backups')->assertExists($dirs[0].'/database.sql.gz');
});

test('retention keeps 7 days and one backup per week for 4 weeks', function () {
    $now = CarbonImmutable::parse('2026-12-20 03:00', 'UTC');
    $names = [];
    for ($i = 0; $i < 40; $i++) {
        $names[] = $now->subDays($i)->format(RunBackup::NAME_FORMAT);
    }
    $names[] = 'not-a-backup';

    $deleted = RunBackup::namesToDelete($names, $now, 7, 4);
    $kept = array_diff($names, $deleted);

    expect($deleted)->not->toContain('not-a-backup')
        ->and(count($kept))->toBeLessThanOrEqual(7 + 1 + 4 + 1)
        ->and($kept)->toContain($now->format(RunBackup::NAME_FORMAT))
        ->and($deleted)->toContain($now->subDays(39)->format(RunBackup::NAME_FORMAT));
});

test('a failed run rings the admins bell', function () {
    Role::findOrCreate('Admin');
    $admin = tap(User::factory()->create())->assignRole('Admin');
    config(['backup.local_path' => '/proc/forbidden-'.uniqid()]);

    $this->artisan('backup:run')->assertFailed();

    expect($admin->notifications()->first()?->data['type'])->toBe('system_alert');
});
