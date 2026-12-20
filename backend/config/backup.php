<?php

return [
    /*
     * Where the archives are written first. Mount a Docker volume here in
     * production so a redeploy of the backend container never wipes them.
     */
    'local_path' => env('BACKUP_LOCAL_PATH', storage_path('backups')),

    // How many runs stay on the server itself (the off-site copy keeps more).
    'keep_local' => (int) env('BACKUP_KEEP_LOCAL', 3),

    /*
     * Off-site copy: any S3-compatible bucket (Cloudflare R2, OVH Object
     * Storage, Backblaze B2, AWS S3). Left empty, backups stay on the server.
     */
    'remote_disk' => env('BACKUP_S3_BUCKET') ? 'backups' : null,

    // Retention: every run of the last N days + one per week (Sunday) for M weeks.
    'keep_daily' => (int) env('BACKUP_KEEP_DAILY', 7),
    'keep_weekly' => (int) env('BACKUP_KEEP_WEEKLY', 4),

    // Folders of storage/app archived next to the database dump.
    'include_paths' => ['app/public', 'app/private'],
];
