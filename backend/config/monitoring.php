<?php

return [
    // Bell alert to the admins when a server error (500) is logged - once per hour per error.
    'error_alerts' => (bool) env('ERROR_ALERTS', env('APP_ENV') === 'production'),

    // Hourly health check: alert when free disk space falls under this percentage.
    'min_free_disk_percent' => (float) env('MONITORING_MIN_FREE_DISK_PERCENT', 10),
];
