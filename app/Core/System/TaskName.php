<?php

namespace App\Core\System;

enum TaskName: string
{
    case Scheduler = 'scheduler';
    case Backup = 'backup';
    case BackupCopy = 'backup-copy';
    case Mail = 'mail';
}
