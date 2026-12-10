<?php

namespace App\Modules\Contract;

use App\Modules\Contract\Console\NotifyContractAlerts;
use Illuminate\Support\ServiceProvider;

class ContractServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        if ($this->app->runningInConsole()) {
            $this->commands([NotifyContractAlerts::class]);
        }
    }
}
