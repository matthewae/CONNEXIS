<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Approval\ApprovalStatus;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceWindow;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RequestCorrection
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly AttendanceWindow $window,
        private readonly AttendanceWriter $writer,
        private readonly SubmitForApproval $submit,
    ) {}

    /**
     * @param  list<AttendanceChange>  $changes
     */
    public function handle(User $actor, Project $project, Carbon $date, array $changes, string $reason): AttendanceCorrection
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, $project);
        $this->window->ensureRecordable($project, $date);

        if ($this->window->isOpen($project, $date)) {
            throw new BusinessRuleViolation('Absensi tanggal ini masih bisa diubah langsung. Muat ulang halaman.');
        }

        return DB::transaction(function () use ($actor, $project, $date, $changes, $reason): AttendanceCorrection {
            // Two people who correct the same day would overwrite each other, so they take turns.
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $pending = AttendanceCorrection::query()->where(['project_id' => $project->id, 'work_date' => $date, 'status' => ApprovalStatus::Pending]);

            if ($pending->exists()) {
                throw new BusinessRuleViolation('Masih ada koreksi untuk tanggal ini yang menunggu persetujuan. Tunggu keputusannya dulu.');
            }

            $accepted = $this->writer->check($project, $date, $changes);

            if ($accepted === []) {
                throw new BusinessRuleViolation('Belum ada absensi yang diubah.');
            }

            $correction = AttendanceCorrection::query()->create([
                'project_id' => $project->id,
                'work_date' => $date,
                'reason' => $reason,
                'status' => ApprovalStatus::Pending,
                'requested_by' => $actor->id,
            ]);
            $correction->lines()->createMany(array_values(array_map(fn (array $row): array => [
                'worker_id' => $row[0]->id,
                'before' => $row[1]->before?->toArray(),
                'after' => $row[1]->after?->toArray(),
            ], $accepted)));

            $this->submit->handle($actor, $correction);

            return $correction;
        }, attempts: 3);
    }
}
