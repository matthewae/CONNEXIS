<?php

namespace App\Core\System;

use App\Core\Access\DefaultRole;
use App\Core\Backup\Actions\RunBackup;
use App\Core\Backup\BackupStore;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Notifications\UserNotice;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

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
        private readonly ModuleRegistry $modules,
    ) {}

    public function __invoke(): void
    {
        $this->tasks->succeeded(TaskName::Scheduler, PHP_VERSION);

        if (! $this->backupIsDue()) {
            return;
        }

        $this->deleteExpiredData();
        $this->runChecks();
        $hadFailed = $this->hasFailed();

        try {
            $this->backup->handle(withFiles: $this->backups->hasRemote());
        } catch (BusinessRuleViolation $exception) {
            // The first failure is news. Repeating it every few hours is not.
            if (! $hadFailed && $this->hasFailed()) {
                $this->notify(new UserNotice('Cadangan malam gagal', $exception->getMessage(), '/pengaturan/server'));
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

    /**
     * A check that breaks must never stop the backup that follows it.
     */
    private function runChecks(): void
    {
        foreach ($this->modules->all() as $module) {
            foreach ($module->nightlyChecks() as $check) {
                try {
                    $notice = app($check)->run();

                    if ($notice !== null) {
                        $this->notify($notice);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    private function notify(UserNotice $notice): void
    {
        $administrators = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query->where('name', DefaultRole::SuperAdministrator->value))
            ->get();

        Notification::send($administrators, $notice);
    }
}
