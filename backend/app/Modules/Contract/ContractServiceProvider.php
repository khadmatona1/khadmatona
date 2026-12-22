<?php

namespace App\Modules\Contract;

use App\Core\Support\Contracts\AgencyIdentity;
use App\Modules\Contract\Console\NotifyContractAlerts;
use App\Modules\Contract\Infrastructure\SettingsAgencyIdentity;
use Illuminate\Support\ServiceProvider;

class ContractServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AgencyIdentity::class, SettingsAgencyIdentity::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        if ($this->app->runningInConsole()) {
            $this->commands([NotifyContractAlerts::class]);
        }
    }
}
