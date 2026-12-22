<?php

namespace App\Modules\Rental\Application\Jobs;

use App\Modules\Rental\Application\StayContractSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Queued so that a slow WhatsApp or mail server never holds up the confirmation. */
class SendStayContractLink implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // One try: a retry after a partial success would message the guest twice.
    public int $tries = 1;

    public function __construct(public readonly int $contractId) {}

    public function handle(StayContractSender $sender): void
    {
        $sender->send($this->contractId);
    }
}
