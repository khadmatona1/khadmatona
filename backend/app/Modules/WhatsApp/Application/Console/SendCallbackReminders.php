<?php

namespace App\Modules\WhatsApp\Application\Console;

use App\Modules\WhatsApp\Application\CrmService;
use Illuminate\Console\Command;

class SendCallbackReminders extends Command
{
    protected $signature = 'whatsapp:remind-callbacks';

    protected $description = 'Notify commercials of WhatsApp conversations set to "Reporté" whose reminder time has come';

    public function handle(CrmService $crm): int
    {
        $count = $crm->sendDueReminders();
        $this->info("{$count} rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
