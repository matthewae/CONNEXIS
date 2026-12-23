<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceWindow;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecordAttendance
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly AttendanceWindow $window,
        private readonly AttendanceWriter $writer,
    ) {}

    /**
     * @param  list<AttendanceChange>  $changes
     * @return int how many workers were changed
     */
    public function handle(User $actor, Project $project, Carbon $date, array $changes): int
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, $project);
        $this->window->ensureRecordable($project, $date);

        if (! $this->window->isOpen($project, $date)) {
            throw new BusinessRuleViolation('Absensi tanggal ini hanya bisa diubah lewat koreksi yang disetujui. Muat ulang halaman.');
        }

        return DB::transaction(fn (): int => $this->writer->write($actor, $project, $date, $changes, 'recorded'), attempts: 3);
    }
}
