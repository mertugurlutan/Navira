<?php

return [
    // scripts/backup.sh writes this file after every successful run (BACKUP_DIR/last_success).
    // Set it on the server so app:production-readiness can verify backups are fresh.
    'last_success_file' => env('BACKUP_LAST_SUCCESS_FILE'),
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),
];
