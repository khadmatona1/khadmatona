<?php

namespace App\Modules\Rental\Console;

use App\Core\Notification\Notifications\SystemAlert;
use App\Models\User;
use App\Modules\Rental\Application\StayContractSender;
use App\Modules\Rental\Domain\Enums\ReservationStatus;
use App\Modules\Rental\Domain\Models\StayContract;
use App\Modules\Rental\Infrastructure\StayContractFiles;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class MaintainStayContracts extends Command
{
    protected $signature = 'rental:maintain-stay-contracts';

    protected $description = 'Remind guests arriving today or tomorrow who have not signed, and delete ID copies past their retention';

    public function handle(StayContractSender $sender, StayContractFiles $files): int
    {
        $today = CarbonImmutable::now((string) config('app.business_timezone'));

        $waiting = StayContract::query()->with('reservation')
            ->whereNull('signed_at')->whereNull('reminded_at')
            ->where('created_at', '<', now()->subHours(12))
            ->whereHas('reservation', fn ($q) => $q->where('status', ReservationStatus::Confirmed->value)
                ->whereDate('check_in_date', '>=', $today->toDateString())
                ->whereDate('check_in_date', '<=', $today->addDay()->toDateString()))
            ->get();
        foreach ($waiting as $contract) {
            $contract->update(['reminded_at' => now()]);
            if (! $contract->isRegistration()) {
                $sender->send($contract->id);
            }
        }
        if ($waiting->isNotEmpty()) {
            $alert = new SystemAlert(
                $waiting->count().' contrat(s) de séjour pas encore signé(s)',
                'Arrivée aujourd’hui ou demain : '.$waiting->map(fn (StayContract $c) => $c->reservation->guest_name)->implode(', ').'.',
            );
            User::role('Admin')->where('is_active', true)->get()->each(fn (User $user) => $user->notify($alert));
        }

        $limit = $today->subDays((int) config('rental.identity_retention_days'))->toDateString();
        $purged = 0;
        StayContract::query()->whereNotNull('identity_document_path')
            ->whereHas('reservation', fn ($q) => $q->withTrashed()->whereDate('check_out_date', '<', $limit))
            ->eachById(function (StayContract $contract) use ($files, &$purged) {
                $files->deleteIdentity($contract);
                $purged++;
            });

        $this->info("{$waiting->count()} reminder(s), {$purged} ID copy(ies) deleted.");

        return self::SUCCESS;
    }
}
