<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use App\Models\User;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\OpenPayroll;
use App\Modules\Workforce\Actions\RequestCashAdvance;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\CashAdvanceData;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeMethod;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\PayrollSheet;
use App\Modules\Workforce\Queries\Payslips;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A project on Saturday evening, the last day of the week from Sunday 20 to Saturday 26 December 2026.
 */
trait PaysWages
{
    private const MONDAY = '2026-12-21';

    private const SATURDAY = '2026-12-26';

    private Project $project;

    private User $clerk;

    private User $supervisor;

    private User $manager;

    private User $finance;

    private Position $mason;

    private function openProject(): void
    {
        $this->travelTo(Carbon::parse(self::SATURDAY.' 18:30'));
        $this->mason = Position::query()->firstOrCreate(['name' => 'Tukang batu']);
        $this->clerk = User::factory()->create(['name' => 'Hana']);
        [$this->project, $this->supervisor, $this->manager, $this->finance] = $this->team();
    }

    /**
     * @return array{Project, User, User, User} a project for the same clerk, with others who decide
     */
    private function team(): array
    {
        $project = Project::factory()->withModules()->create();
        $project->members()->create(['user_id' => $this->clerk->id, 'role_id' => Role::fromDefault(DefaultRole::WorkforceAdministrator)->id]);

        return [
            $project,
            $this->memberOf($project, DefaultRole::SiteSupervisor),
            $this->memberOf($project, DefaultRole::ProjectManager),
            $this->memberOf($project, DefaultRole::FinanceOfficer),
        ];
    }

    private function mason(string $name = 'Budi', string $dailyRate = '150000'): Worker
    {
        return Worker::factory()->onCrewOf($this->project)->earning($dailyRate)->create(['name' => $name, 'position_id' => $this->mason->id]);
    }

    private function attend(Worker $worker, string $date, AttendanceStatus $status = AttendanceStatus::Present, ?Project $project = null): Attendance
    {
        $project ??= $this->project;
        $day = Carbon::parse($date);
        $sheet = AttendanceSheet::query()->where(['project_id' => $project->id, 'work_date' => $day])->first()
            ?? AttendanceSheet::query()->create(['project_id' => $project->id, 'work_date' => $day, 'recorded_by' => $this->clerk->id]);

        return $sheet->attendances()->create([
            'project_id' => $project->id,
            'worker_id' => $worker->id,
            'work_date' => $day,
            'worker_class' => $worker->class,
            'position_id' => $worker->position_id,
            'status' => $status,
            'day_fraction' => $status->dayFraction(),
            'checked_out_at' => $status->isAtWork() ? '16:00' : null,
        ]);
    }

    /**
     * Present from Monday until Saturday.
     */
    private function attendWeek(Worker $worker, string $monday = self::MONDAY, ?Project $project = null): void
    {
        foreach (range(0, 5) as $day) {
            $this->attend($worker, Carbon::parse($monday)->addDays($day)->toDateString(), project: $project);
        }
    }

    private function overtime(Worker $worker, string $date, int $minutes): OvertimeCandidate
    {
        $assignment = OvertimeAssignment::query()->create([
            'number' => fake()->unique()->numerify('SPKL-####'),
            'project_id' => $this->project->id,
            'work_date' => $date,
            'purpose' => 'Cor kolom',
            'planned_end' => '19:00',
            'method' => OvertimeMethod::Manual,
            'requested_count' => 1,
            'status' => OvertimeStatus::Completed,
            'created_by' => $this->supervisor->id,
        ]);

        return $assignment->candidates()->create([
            'worker_id' => $worker->id,
            'worker_class' => $worker->class,
            'starts_at' => '16:00',
            'recent_count' => 0,
            'status' => OvertimeCandidateStatus::Accepted,
            'ended_at' => Carbon::parse('16:00')->addMinutes($minutes)->format('H:i'),
            'minutes' => $minutes,
        ]);
    }

    private function christmas(): Holiday
    {
        return Holiday::query()->create(['holiday_on' => '2026-12-25', 'name' => 'Hari Natal', 'created_by' => $this->clerk->id]);
    }

    private function requested(Worker $worker, string $amount, string $requestedOn, ?Project $project = null): CashAdvance
    {
        return app(RequestCashAdvance::class)->handle($this->clerk, $project ?? $this->project, new CashAdvanceData($worker->id, $amount, 'Biaya sekolah', Carbon::parse($requestedOn)));
    }

    /**
     * A cash advance that the worker has received.
     */
    private function advance(Worker $worker, string $amount, string $paidOn = '2026-12-23', ?Project $project = null, ?User $manager = null): CashAdvance
    {
        $project ??= $this->project;
        $advance = $this->requested($worker, $amount, $paidOn, $project);
        $this->approve($advance, $manager ?? $this->manager);
        app(SettleCashAdvance::class)->pay($this->clerk, $project, [$advance->id], Carbon::parse($paidOn));

        return $advance->refresh();
    }

    private function approve(Model $subject, User ...$approvers): void
    {
        foreach (array_values($approvers) as $index => $approver) {
            app(DecideApproval::class)->approve($approver, $this->requestOf($subject)->id, $index + 1);
        }
    }

    private function requestOf(Model $subject): ApprovalRequest
    {
        return ApprovalRequest::query()->whereMorphedTo('approvable', $subject)->latest('id')->firstOrFail();
    }

    private function period(string $date = self::MONDAY, ?Project $project = null): PayrollPeriod
    {
        return app(OpenPayroll::class)->handle($this->clerk, $project ?? $this->project, Carbon::parse($date));
    }

    private function sheet(PayrollPeriod $period): PayrollSheet
    {
        return app(Payslips::class)->of($period->refresh());
    }

    private function slip(PayrollPeriod $period, Worker $worker): Payslip
    {
        return $this->sheet($period)->payslips[$worker->id];
    }

    private function submitted(PayrollPeriod $period): PayrollPeriod
    {
        app(ChangePayroll::class)->submit($this->clerk, $period, $this->sheet($period)->fingerprint());

        return $period->refresh();
    }

    private function approved(PayrollPeriod $period): PayrollPeriod
    {
        $this->approve($this->submitted($period), $this->manager, $this->finance);

        return $period->refresh();
    }

    /**
     * @return list<array{string, string, string}> description, quantity, and amount of every line
     */
    private function lines(Payslip $payslip): array
    {
        return array_values($payslip->lines->map(fn ($line): array => [$line->description, rtrim(rtrim($line->quantity, '0'), '.'), (string) (int) $line->amount])->all());
    }

    private function set(string $key, mixed $value): void
    {
        Setting::query()->create(['key' => $key, 'value' => $value, 'effective_from' => '2026-01-01']);
        $this->app->forgetScopedInstances();
    }
}
