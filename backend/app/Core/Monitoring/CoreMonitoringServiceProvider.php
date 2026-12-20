<?php

namespace App\Core\Monitoring;

use App\Core\Monitoring\Console\CheckSystemHealth;
use Illuminate\Support\ServiceProvider;

/** Error alerts and the hourly health check (scheduled in routes/console.php). */
class CoreMonitoringServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdminAlerter::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CheckSystemHealth::class]);
        }
    }
}
