<?php

namespace App\Modules\WhatsApp\Application\Console;

use App\Modules\WhatsApp\Application\LeadBot\LeadFollowUps;
use Illuminate\Console\Command;

class SendLeadFollowUps extends Command
{
    protected $signature = 'whatsapp:lead-followups';

    protected $description = 'Lead bot: remind customers who stopped answering (free messages only), then hand them to the commercial';

    public function handle(LeadFollowUps $followUps): int
    {
        $count = $followUps->run();
        $this->info("{$count} relance(s).");

        return self::SUCCESS;
    }
}
