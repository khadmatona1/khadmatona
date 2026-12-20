<?php

namespace App\Modules\Rental\Console;

use App\Modules\Rental\Application\CalendarSyncService;
use Illuminate\Console\Command;

class SyncRentalCalendars extends Command
{
    protected $signature = 'rental:sync-calendars';

    protected $description = 'Import the Airbnb / Booking.com iCal links and close the taken dates on the site';

    public function handle(CalendarSyncService $sync): int
    {
        $result = $sync->syncAll();
        $this->info("{$result['feeds']} calendar(s) synced, {$result['errors']} error(s).");

        return self::SUCCESS;
    }
}
