<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// The "À rappeler" timer: every minute, notify the responsible commercial of
// leads whose scheduled callback time has arrived. Needs the scheduler
// running (`artisan schedule:work` - a supervisor program in the Docker
// setup, a `* * * * * artisan schedule:run` cron entry in production).
Schedule::command('leads:notify-callbacks')->everyMinute()->withoutOverlapping();

// Visitor analytics retention: drops rows older than
// config('analytics.retention_days'), off-peak.
Schedule::command('analytics:prune')->dailyAt('03:30')->withoutOverlapping();

// Ads Manager: mirror Meta campaigns, ads and daily insights (no-op until Meta Ads is connected).
Schedule::command('ads:sync')->everyFifteenMinutes()->withoutOverlapping();

// Réseaux sociaux: publish the planned Instagram posts whose time has come.
Schedule::command('social:publish-due')->everyMinute()->withoutOverlapping();

// WhatsApp CRM: "Reporté" conversations remind their commercial (the day before by default).
Schedule::command('whatsapp:remind-callbacks')->everyMinute()->withoutOverlapping();
Schedule::command('whatsapp:alert-unanswered')->everyFiveMinutes()->withoutOverlapping();
// Lead bot: free reminders to customers who stopped answering, then a task for the commercial.
Schedule::command('whatsapp:lead-followups')->everyFiveMinutes()->withoutOverlapping();

// Contrats: lease end, unpaid rent, rent revision, unsigned links -> bell for the commercial + admins.
Schedule::command('contracts:notify-alerts')->dailyAt('09:00')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Airbnb / Booking.com calendars: close on the site the dates sold there.
Schedule::command('rental:sync-calendars')->everyFifteenMinutes()->withoutOverlapping();

// Stay contracts: remind guests arriving soon who haven't signed; delete ID copies past their retention.
Schedule::command('rental:maintain-stay-contracts')->dailyAt('10:00')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Nightly backup (database + uploaded files), off-site when BACKUP_S3_* is set.
Schedule::command('backup:run')->dailyAt('03:00')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Hourly self-check (backups, disk, failed jobs) -> admins' bell.
Schedule::command('system:health')->hourly()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
