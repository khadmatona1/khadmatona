<?php

namespace App\Modules\Contract\Console;

use App\Core\Notification\Notifications\ContractAlertDue;
use App\Models\User;
use App\Modules\Contract\Application\ContractService;
use App\Modules\Contract\Domain\Models\Contract;
use Illuminate\Console\Command;

/** Once a day: each new alert goes to the contract's commercial and to the admins (bell). */
class NotifyContractAlerts extends Command
{
    protected $signature = 'contracts:notify-alerts';

    protected $description = 'Notify commercials and admins of contract alerts (lease end, unpaid rent, unsigned links...)';

    public function handle(ContractService $contracts): int
    {
        $contracts->expireStale();
        $admins = User::role('Admin')->where('is_active', true)->get();
        $sent = 0;
        foreach (collect($contracts->alerts())->groupBy('contract_id') as $contractId => $alerts) {
            $contract = Contract::find($contractId);
            if (! $contract) {
                continue;
            }
            $done = $contract->alerts_sent ?? [];
            foreach ($alerts as $alert) {
                if (in_array($alert['key'], $done, true)) {
                    continue;
                }
                $recipients = $admins->when($contract->commercial_id, fn ($c) => $c->push(User::find($contract->commercial_id)))->filter()->unique('id');
                foreach ($recipients as $user) {
                    $user->notify(new ContractAlertDue($contract->id, $contract->reference, $alert['level'], $alert['kind'], $alert['title']));
                }
                $done[] = $alert['key'];
                $sent++;
            }
            $contract->forceFill(['alerts_sent' => array_slice($done, -50)])->saveQuietly();
        }
        $this->info($sent.' alert(s) sent.');

        return self::SUCCESS;
    }
}
