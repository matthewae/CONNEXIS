<?php

namespace App\Core\System;

use App\Core\Access\DefaultRole;
use App\Core\Backup\Actions\RunBackup;
use App\Core\Backup\BackupStore;
use App\Core\Notifications\UserNotice;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The only scheduled task. It decides by itself what is due, so work that was missed because cron ran
 * late or rarely is done at the next run.
 *
 * Everything runs inside this process. The hosting blocks proc_open(), which scheduled commands need.
 */
final class RunMaintenance
{
    private const BACKUP_FROM_HOUR = 1;

    private const HOURS_BEFORE_RETRY = 3;

    public function __construct(
        private readonly SystemTasks $tasks,
        private readonly BackupStore $backups,
        private readonly RunBackup $backup,
    ) {}

    public function __invoke(): void
    {
        $this->tasks->succeeded(TaskName::Scheduler, PHP_VERSION);

        if (! $this->backupIsDue()) {
            return;
        }

        $this->deleteExpiredData();
        $hadFailed = $this->hasFailed();

        try {
            $this->backup->handle(withFiles: $this->backups->hasRemote());
        } catch (BusinessRuleViolation $exception) {
            // The first failure is news. Repeating it every few hours is not.
            if (! $hadFailed && $this->hasFailed()) {
                $this->notify($exception->getMessage());
            }
        }
    }

    private function backupIsDue(): bool
    {
        $latest = $this->backups->latestDatabase();
        $task = $this->tasks->find(TaskName::Backup);

        return now()->hour >= self::BACKUP_FROM_HOUR
            && ($latest === null || ! $latest->createdAt->isToday())
            && ($task?->hasFailed() !== true || $task->failed_at?->lt(now()->subHours(self::HOURS_BEFORE_RETRY)));
    }

    private function hasFailed(): bool
    {
        return $this->tasks->find(TaskName::Backup)?->hasFailed() === true
            || $this->tasks->find(TaskName::BackupCopy)?->hasFailed() === true;
    }

    /**
     * The database cache keeps expired rows until something asks for them again.
     */
    private function deleteExpiredData(): void
    {
        DB::table('cache')->where('expiration', '<', now()->getTimestamp())->delete();
        DB::table('cache_locks')->where('expiration', '<', now()->getTimestamp())->delete();
        Artisan::call('auth:clear-resets');
    }

    private function notify(string $message): void
    {
        $administrators = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query->where('name', DefaultRole::SuperAdministrator->value))
            ->get();

        Notification::send($administrators, new UserNotice('Cadangan malam gagal', $message, '/pengaturan/server'));
    }
}
