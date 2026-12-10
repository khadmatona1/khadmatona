<?php

namespace App\Core\Notification\Notifications;

use Illuminate\Notifications\Notification;

class ContractAlertDue extends Notification
{
    public function __construct(
        private readonly int $contractId,
        private readonly string $reference,
        private readonly string $level,
        private readonly string $kind,
        private readonly string $title,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'contract_alert', 'contract_id' => $this->contractId, 'reference' => $this->reference, 'level' => $this->level, 'kind' => $this->kind, 'title' => $this->title];
    }
}
