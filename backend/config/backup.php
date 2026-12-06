<?php

return [
    // scripts/backup.sh writes this file after every successful run (BACKUP_DIR/last_success).
    // Set it on the server so app:production-readiness can verify backups are fresh.
    'directory' => env('BACKUP_DIR', '/var/backups/artius'),
    'age_recipient' => env('BACKUP_AGE_RECIPIENT'),
    'encryption_required' => filter_var(env('BACKUP_ENCRYPTION_REQUIRED', false), FILTER_VALIDATE_BOOL),
    'last_success_file' => env('BACKUP_LAST_SUCCESS_FILE'),
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),
];
