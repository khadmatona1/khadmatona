<?php

namespace App\Core\Backup;

use App\Core\Backup\Console\RunBackup;
use Illuminate\Support\ServiceProvider;

/** Nightly database + files backups (scheduled in routes/console.php). */
class CoreBackupServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RunBackup::class]);
        }
    }
}
