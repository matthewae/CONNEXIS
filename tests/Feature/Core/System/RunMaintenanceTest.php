<?php

namespace Tests\Feature\Core\System;

use App\Core\Access\DefaultRole;
use App\Core\Backup\BackupStore;
use App\Core\Notifications\UserNotice;
use App\Core\System\RunMaintenance;
use App\Core\System\SystemTasks;
use App\Core\System\TaskName;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RunMaintenanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function countBackupsAfterRunAt(string $time): int
    {
        $this->travelTo($time);
        app(RunMaintenance::class)();

        return count(app(BackupStore::class)->all());
    }

    public function test_scheduled_work_never_starts_another_process_and_fits_a_cron_of_fifteen_minutes(): void
    {
        $events = app(Schedule::class)->events();

        $this->assertNotEmpty($events);
        $this->assertContainsOnlyInstancesOf(CallbackEvent::class, $events);
        $this->assertSame(['*/15 * * * *'], array_unique(array_map(fn (CallbackEvent $event): string => $event->expression, $events)));
    }

    public function test_the_database_is_backed_up_once_every_night(): void
    {
        $this->assertSame(0, $this->countBackupsAfterRunAt('2026-12-23 00:45'));
        $this->assertSame(1, $this->countBackupsAfterRunAt('2026-12-23 01:00'));
        $this->assertSame(1, $this->countBackupsAfterRunAt('2026-12-23 01:15'));
        $this->assertSame(1, $this->countBackupsAfterRunAt('2026-12-24 00:45'));
        $this->assertSame(2, $this->countBackupsAfterRunAt('2026-12-24 01:00'));
    }

    public function test_a_night_without_cron_is_made_up_for_later_that_day(): void
    {
        $this->assertSame(1, $this->countBackupsAfterRunAt('2026-12-23 01:00'));
        $this->assertSame(2, $this->countBackupsAfterRunAt('2026-12-24 09:30'));
    }

    public function test_every_run_is_remembered_with_the_php_version_of_cron(): void
    {
        $this->travelTo('2026-12-23 00:15');

        app(RunMaintenance::class)();

        $task = app(SystemTasks::class)->find(TaskName::Scheduler);
        $this->assertTrue($task->succeeded_at->equalTo('2026-12-23 00:15'));
        $this->assertSame(PHP_VERSION, $task->message);
    }

    public function test_administrators_hear_about_a_failing_backup_only_once(): void
    {
        Notification::fake();
        Storage::fake('luar');
        config(['backup.remote_disk' => 'luar', 'backup.password' => null]);
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
        $manager = $this->userWithRole(DefaultRole::ProjectManager);

        $this->countBackupsAfterRunAt('2026-12-23 01:00');
        $this->countBackupsAfterRunAt('2026-12-24 01:00');

        Notification::assertSentToTimes($administrator, UserNotice::class, 1);
        Notification::assertNotSentTo($manager, UserNotice::class);
    }

    public function test_expired_cache_rows_are_deleted(): void
    {
        $this->travelTo('2026-12-23 01:00');
        DB::table('cache')->insert([
            ['key' => 'lama', 'value' => '1', 'expiration' => now()->subHour()->getTimestamp()],
            ['key' => 'berlaku', 'value' => '1', 'expiration' => now()->addHour()->getTimestamp()],
        ]);

        app(RunMaintenance::class)();

        $this->assertSame(['berlaku'], DB::table('cache')->pluck('key')->all());
    }
}
