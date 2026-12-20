<?php

namespace App\Core\Backup\Console;

use App\Core\Notification\Notifications\SystemAlert;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Nightly backup: database dump + uploaded files (storage/app), kept on the
 * server and, when a bucket is configured, copied off-site with a
 * 7 daily / 4 weekly retention. A failure rings the admins' bell.
 *
 * Restore: see docs in DOCKER_COMPOSE_DEPLOYMENT.md ("Backups").
 */
class RunBackup extends Command
{
    protected $signature = 'backup:run {--no-files : Only dump the database}';

    protected $description = 'Back up the database and uploaded files (local + off-site bucket)';

    public const NAME_FORMAT = 'Y-m-d_His';

    public function handle(): int
    {
        $started = CarbonImmutable::now('UTC');
        $name = $started->format(self::NAME_FORMAT);
        $dir = rtrim((string) config('backup.local_path'), '/').'/'.$name;

        try {
            File::ensureDirectoryExists($dir);
            $files = [$this->dumpDatabase($dir)];
            if (! $this->option('no-files')) {
                $archive = $this->archiveFiles($dir);
                if ($archive) {
                    $files[] = $archive;
                }
            }

            $remote = config('backup.remote_disk');
            if ($remote) {
                $disk = Storage::disk($remote);
                foreach ($files as $file) {
                    $stream = fopen($file, 'r');
                    $disk->writeStream($name.'/'.basename($file), $stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                $this->pruneRemote($started);
            }
            $this->pruneLocal();

            $size = array_sum(array_map('filesize', $files));
            File::put(rtrim((string) config('backup.local_path'), '/').'/last-success.json', json_encode([
                'name' => $name,
                'at' => $started->toIso8601String(),
                'bytes' => $size,
                'offsite' => (bool) $remote,
            ]));
            $this->info(sprintf('Backup %s done (%.1f MB)%s.', $name, $size / 1048576, $remote ? ', copied off-site' : ', kept on the server only'));

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('Backup failed', ['exception' => $e]);
            $this->error('Backup failed: '.$e->getMessage());
            $this->alertAdmins($e->getMessage());

            return self::FAILURE;
        }
    }

    private function dumpDatabase(string $dir): string
    {
        $connection = config('database.connections.'.config('database.default'));

        if (($connection['driver'] ?? null) === 'sqlite') {
            File::copy($connection['database'], $dir.'/database.sqlite');
            $this->gzip($dir.'/database.sqlite');

            return $dir.'/database.sqlite.gz';
        }

        // Dumped in PHP over the app's own connection: no mysqldump binary in
        // the image, no client/server auth-plugin or TLS mismatch to break it.
        $target = $dir.'/database.sql.gz';
        // Own connection: the snapshot transaction must not touch the app's one.
        config(['database.connections.backup_dump' => $connection]);
        $tables = (new MysqlDumper(DB::connection('backup_dump')))->dump($target);
        DB::purge('backup_dump');
        if ($tables === 0) {
            throw new \RuntimeException('Database dump is empty.');
        }

        return $target;
    }

    private function archiveFiles(string $dir): ?string
    {
        $paths = array_values(array_filter(
            (array) config('backup.include_paths'),
            fn (string $path) => is_dir(storage_path($path)),
        ));
        if ($paths === []) {
            return null;
        }
        $target = $dir.'/files.tar.gz';
        $process = new Process(array_merge(['tar', '-czf', $target, '-C', storage_path()], $paths), null, null, null, 1800);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new \RuntimeException('Files archive failed: '.trim($process->getErrorOutput()));
        }

        return $target;
    }

    private function gzip(string $file): void
    {
        $in = fopen($file, 'rb');
        $out = gzopen($file.'.gz', 'wb6');
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1048576));
        }
        fclose($in);
        gzclose($out);
        unlink($file);
    }

    private function pruneLocal(): void
    {
        $root = rtrim((string) config('backup.local_path'), '/');
        $dirs = collect(File::directories($root))
            ->filter(fn (string $d) => $this->parseName(basename($d)) !== null)
            ->sortDesc()
            ->values();
        foreach ($dirs->slice(max(1, (int) config('backup.keep_local'))) as $old) {
            File::deleteDirectory($old);
        }
    }

    private function pruneRemote(CarbonImmutable $now): void
    {
        $disk = Storage::disk(config('backup.remote_disk'));
        $names = collect($disk->directories())->map(fn ($d) => basename($d));
        foreach (self::namesToDelete($names->all(), $now, (int) config('backup.keep_daily'), (int) config('backup.keep_weekly')) as $name) {
            $disk->deleteDirectory($name);
        }
    }

    /**
     * Retention: keep every backup of the last $daily days, and the newest
     * backup of each of the last $weekly weeks. Unknown names are never deleted.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function namesToDelete(array $names, CarbonImmutable $now, int $daily, int $weekly): array
    {
        $parsed = [];
        foreach ($names as $name) {
            $date = self::parseName($name);
            if ($date) {
                $parsed[$name] = $date;
            }
        }
        arsort($parsed);

        $keep = [];
        $weeksSeen = [];
        $dailyLimit = $now->subDays($daily);
        $weeklyLimit = $now->subWeeks($weekly);
        foreach ($parsed as $name => $date) {
            if ($date->greaterThanOrEqualTo($dailyLimit)) {
                $keep[$name] = true;
            }
            $week = $date->format('o-W');
            if ($date->greaterThanOrEqualTo($weeklyLimit) && ! isset($weeksSeen[$week])) {
                $weeksSeen[$week] = true;
                $keep[$name] = true;
            }
        }

        return array_values(array_filter(array_keys($parsed), fn ($name) => ! isset($keep[$name])));
    }

    private static function parseName(string $name): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}$/', $name)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat(self::NAME_FORMAT, $name, 'UTC');

        return $date ?: null;
    }

    private function alertAdmins(string $message): void
    {
        try {
            User::role('Admin')->where('is_active', true)->get()
                ->each(fn (User $u) => $u->notify(new SystemAlert('La sauvegarde de cette nuit a échoué', $message)));
        } catch (Throwable) {
            // The database itself may be what failed - the log line above is enough then.
        }
    }
}
