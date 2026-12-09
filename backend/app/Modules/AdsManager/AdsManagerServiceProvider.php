<?php

namespace App\Modules\AdsManager;

use App\Modules\AdsManager\Application\Console\SyncAdsCommand;
use App\Modules\AdsManager\Application\Listeners\MirrorCrmStatusOnProspect;
use App\Modules\AdsManager\Application\Listeners\RecordWhatsAppAdReferral;
use App\Modules\WhatsApp\Domain\Events\ConversationCrmStatusChanged;
use App\Modules\WhatsApp\Domain\Events\WhatsAppMessageReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AdsManagerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Event::listen(WhatsAppMessageReceived::class, RecordWhatsAppAdReferral::class);
        Event::listen(ConversationCrmStatusChanged::class, MirrorCrmStatusOnProspect::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SyncAdsCommand::class]);
        }
    }
}
