<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Password
    |--------------------------------------------------------------------------
    |
    | Backups are encrypted with this password (AES-256) and can be opened with
    | 7-Zip. Without it, backups stay on the server and cannot be downloaded or
    | copied elsewhere. Keep a copy of the password outside the hosting.
    |
    */

    'password' => env('BACKUP_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Copy Outside the Hosting
    |--------------------------------------------------------------------------
    |
    | The name of a disk in config/filesystems.php that is not on this server.
    | Every night the database and new documents are copied to it. Leave it
    | empty to keep backups on the server only.
    |
    */

    'remote_disk' => env('BACKUP_DISK'),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Days to keep backups. Copies of documents outside the hosting are never
    | deleted, because every copy holds different files.
    |
    */

    'keep_local_days' => (int) env('BACKUP_KEEP_LOCAL_DAYS', 14),

    'keep_remote_days' => (int) env('BACKUP_KEEP_REMOTE_DAYS', 90),

];
