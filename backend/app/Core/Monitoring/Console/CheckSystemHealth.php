<?php

namespace App\Core\Monitoring\Console;

use App\Core\Monitoring\AdminAlerter;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** Hourly self-check: backups, disk space, failed background jobs. Problems go to the admins' bell. */
class CheckSystemHealth extends Command
{
    protected $signature = 'system:health';

    protected $description = 'Check backups, disk space and failed jobs, and alert the admins';

    public function handle(AdminAlerter $alerter): int
    {
        $problems = array_filter([$this->backup(), $this->disk(), $this->failedJobs()]);

        foreach ($problems as [$key, $title, $detail]) {
            $alerter->alert('health:'.$key, $title, $detail, 6 * 3600);
            $this->warn($title.' - '.$detail);
        }
        if ($problems === []) {
            $this->info('All good.');
        }

        return self::SUCCESS;
    }

    /** @return array{0: string, 1: string, 2: string}|null */
    private function backup(): ?array
    {
        $file = rtrim((string) config('backup.local_path'), '/').'/last-success.json';
        $at = File::exists($file) ? (json_decode((string) File::get($file), true)['at'] ?? null) : null;
        $hours = $at ? CarbonImmutable::parse($at)->diffInHours(now(), true) : null;

        if ($hours !== null && $hours <= 26) {
            return null;
        }

        return ['backup', 'Pas de sauvegarde récente', $hours === null ? 'Aucune sauvegarde réussie trouvée sur le serveur.' : 'Dernière sauvegarde réussie il y a '.(int) $hours.' h.'];
    }

    /** @return array{0: string, 1: string, 2: string}|null */
    private function disk(): ?array
    {
        $path = storage_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        if (! $total || $free === false) {
            return null;
        }
        $percent = $free / $total * 100;

        return $percent >= (float) config('monitoring.min_free_disk_percent')
            ? null
            : ['disk', 'Disque du serveur presque plein', sprintf('Il reste %.1f%% (%.1f Go) d’espace libre.', $percent, $free / 1024 ** 3)];
    }

    /** @return array{0: string, 1: string, 2: string}|null */
    private function failedJobs(): ?array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return null;
        }
        $count = DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();

        return $count === 0 ? null : ['jobs', 'Tâches en arrière-plan en échec', $count.' tâche(s) ont échoué depuis une heure (envois WhatsApp, synchronisations...).'];
    }
}
