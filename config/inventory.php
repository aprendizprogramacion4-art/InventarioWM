<?php

return [
    'reviewer_id' => (int) env('INVENTORY_REVIEWER_ID', 0),
    'critical_units' => max(1, (int) env('INVENTORY_CRITICAL_UNITS', 100)),
    'profile' => (bool) env('INVENTORY_PROFILE', false),
    'slow_query_ms' => max(1, (int) env('INVENTORY_SLOW_QUERY_MS', 100)),
    'idle_minutes' => (int) env('INVENTORY_IDLE_MINUTES', 30),
    'admin_totp' => env('INVENTORY_ADMIN_TOTP', ''),
    'admin_username' => env('INVENTORY_ADMIN_USERNAME', 'admin'),
    'admin_password_hash' => env('INVENTORY_ADMIN_PASSWORD_HASH'),
    'backup_directory' => storage_path('app/private/backups'),
    'backup_retention' => (int) env('INVENTORY_BACKUP_RETENTION', 14),
];
