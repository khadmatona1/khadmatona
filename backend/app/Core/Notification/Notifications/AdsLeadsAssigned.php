<?php

namespace App\Core\Notification\Notifications;

use Illuminate\Notifications\Notification;

/** The admin gave a commercial ad leads to call ("Leads pubs"). */
class AdsLeadsAssigned extends Notification
{
    public function __construct(private readonly int $count, private readonly string $assignedBy) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'ads_leads_assigned', 'count' => $this->count, 'assigned_by' => $this->assignedBy];
    }
}
