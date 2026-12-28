<?php

return [
    'idle_minutes' => (int) env('INVENTORY_IDLE_MINUTES', 30),
    'admin_username' => env('INVENTORY_ADMIN_USERNAME', 'admin'),
    'admin_password_hash' => env('INVENTORY_ADMIN_PASSWORD_HASH'),
    'backup_directory' => storage_path('app/private/backups'),
    'backup_retention' => (int) env('INVENTORY_BACKUP_RETENTION', 14),
];
