<?php

namespace App\Modules\WhatsApp\Application\Console;

use App\Modules\WhatsApp\Application\CrmExtrasService;
use Illuminate\Console\Command;

class AlertUnansweredConversations extends Command
{
    protected $signature = 'whatsapp:alert-unanswered';

    protected $description = 'Notify admins of WhatsApp customers waiting more than 15 minutes for an answer';

    public function handle(CrmExtrasService $extras): int
    {
        $this->info($extras->alertUnanswered().' alerte(s).');

        return self::SUCCESS;
    }
}
