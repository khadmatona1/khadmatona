<?php

return [
    // Copies of guests' IDs are deleted this many days after check-out (the
    // guest is told so before signing). One year is how long law 80-14
    // (art. 38) asks lodgings to keep the guest forms.
    'identity_retention_days' => (int) env('RENTAL_IDENTITY_RETENTION_DAYS', 365),
];
