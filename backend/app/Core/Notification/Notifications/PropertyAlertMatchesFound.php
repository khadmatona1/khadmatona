<?php

namespace App\Core\Notification\Notifications;

use Illuminate\Notifications\Notification;

/** A newly published listing matches saved searches: the team can call those clients. */
class PropertyAlertMatchesFound extends Notification
{
    /** @param  list<string>  $phones */
    public function __construct(
        private readonly int $propertyId,
        private readonly string $propertyTitle,
        private readonly int $count,
        private readonly array $phones,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'property_alert_matches', 'property_id' => $this->propertyId, 'property_title' => $this->propertyTitle, 'count' => $this->count, 'phones' => array_slice($this->phones, 0, 5)];
    }
}
