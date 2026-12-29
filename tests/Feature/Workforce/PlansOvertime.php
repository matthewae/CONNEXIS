<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\Actions\ChangeOvertime;
use App\Modules\Workforce\Actions\PlanOvertime;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimePlan;
use Illuminate\Support\Carbon;

/**
 * A project on a Wednesday afternoon, with a supervisor who plans overtime and a manager who approves it.
 */
trait PlansOvertime
{
    private const DATE = '2026-12-23';

    private Project $project;

    private User $supervisor;

    private User $manager;

    private function openProject(): void
    {
        $this->travelTo(Carbon::parse(self::DATE.' 15:00'));
        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
    }

    /**
     * An external worker, who works from 08.00 to 16.00, with a record for the day.
     */
    private function worker(string $name, AttendanceStatus $status = AttendanceStatus::Present, ?string $checkedOutAt = '16:00'): Worker
    {
        $worker = Worker::factory()->onCrewOf($this->project)->create(['name' => $name]);
        $this->attend($worker, $status, $checkedOutAt);

        return $worker;
    }

    private function attend(Worker $worker, AttendanceStatus $status = AttendanceStatus::Present, ?string $checkedOutAt = null, string $date = self::DATE, ?Project $project = null): Attendance
    {
        $project ??= $this->project;
        $day = Carbon::parse($date);
        $sheet = AttendanceSheet::query()->where(['project_id' => $project->id, 'work_date' => $day])->first()
            ?? AttendanceSheet::query()->create(['project_id' => $project->id, 'work_date' => $day, 'recorded_by' => $this->supervisor->id]);

        return $sheet->attendances()->create([
            'project_id' => $project->id,
            'worker_id' => $worker->id,
            'work_date' => $day,
            'worker_class' => $worker->class,
            'position_id' => $worker->position_id,
            'status' => $status,
            'day_fraction' => $status->dayFraction(),
            'checked_out_at' => $status->isAtWork() ? $checkedOutAt : null,
        ]);
    }

    private function pick(Worker ...$workers): OvertimeAssignment
    {
        return $this->pickOn(self::DATE, ...$workers);
    }

    private function pickOn(string $date, Worker ...$workers): OvertimeAssignment
    {
        return app(PlanOvertime::class)->pick($this->supervisor, $this->project, Carbon::parse($date), new OvertimePlan('Cor kolom', '18:00'),
            array_map(fn (Worker $worker): int => $worker->id, array_values($workers)));
    }

    private function draw(int $count): OvertimeAssignment
    {
        return app(PlanOvertime::class)->draw($this->supervisor, $this->project, Carbon::parse(self::DATE), new OvertimePlan('Cor kolom', '18:00'), $count);
    }

    private function approved(OvertimeAssignment $overtime): OvertimeAssignment
    {
        app(ChangeOvertime::class)->accept($this->supervisor, $overtime);
        app(ChangeOvertime::class)->submit($this->supervisor, $overtime);
        app(DecideApproval::class)->approve($this->manager, $this->request($overtime)->id, 1);

        return $overtime->refresh();
    }

    private function request(OvertimeAssignment $overtime): ApprovalRequest
    {
        return ApprovalRequest::query()->whereMorphedTo('approvable', $overtime)->latest('id')->firstOrFail();
    }

    private function candidate(OvertimeAssignment $overtime, Worker $worker): OvertimeCandidate
    {
        return $overtime->candidates()->whereBelongsTo($worker)->sole();
    }
}
