<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\CashAdvanceData;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\WageHistory;
use App\Modules\Workforce\WorkDate;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Asks for a cash advance. It goes straight to the approver, and comes back here when it is rejected.
 */
final class RequestCashAdvance
{
    private const NUMBER_CODE = 'KSB';

    public function __construct(
        private readonly WorkerAccess $access,
        private readonly DocumentNumberer $numberer,
        private readonly Settings $settings,
        private readonly SubmitForApproval $submit,
        private readonly WageHistory $history,
    ) {}

    public function handle(User $actor, Project $project, CashAdvanceData $data): CashAdvance
    {
        $this->ensurePossible($actor, $project, $data);

        return DB::transaction(function () use ($actor, $project, $data): CashAdvance {
            $advance = CashAdvance::query()->create([
                ...$this->attributes($project, $data),
                'number' => $this->numberer->next(self::NUMBER_CODE, $project, $data->requestedOn),
                'project_id' => $project->id,
                'status' => CashAdvanceStatus::Draft,
                'created_by' => $actor->id,
            ])->setRelation('project', $project);
            $this->history->record($advance, 'created', after: $this->describe($advance));
            $this->send($actor, $advance);

            return $advance;
        }, attempts: 3);
    }

    /**
     * Changes a request that was rejected or withdrawn, and sends it to the approver again.
     */
    public function revise(User $actor, CashAdvance $advance, CashAdvanceData $data): void
    {
        DB::transaction(function () use ($actor, $advance, $data): void {
            $advance = CashAdvance::query()->with('project')->lockForUpdate()->findOrFail($advance->id);
            $this->ensurePossible($actor, $advance->project, $data);

            if (! $advance->status->isEditable()) {
                throw new BusinessRuleViolation('Kasbon ini sudah diproses, jadi isinya tidak bisa diubah lagi.');
            }

            $before = $this->describe($advance);
            $advance->update($this->attributes($advance->project, $data));
            $after = $this->describe($advance->unsetRelation('worker'));

            if ($after !== $before) {
                $this->history->record($advance, 'updated', array_diff_assoc($before, $after), array_diff_assoc($after, $before));
            }

            $this->send($actor, $advance);
        }, attempts: 3);
    }

    /**
     * The first day on which cash advances are paid, from the day of the request on.
     */
    public function payday(Project $project, Carbon $requestedOn): Carbon
    {
        return WorkDate::next($requestedOn, (int) $this->settings->get('workforce.cash_advance.payday', $project, $requestedOn));
    }

    private function send(User $actor, CashAdvance $advance): void
    {
        $this->submit->handle($actor, $advance);
        $advance->update(['status' => CashAdvanceStatus::Pending]);
    }

    private function ensurePossible(User $actor, Project $project, CashAdvanceData $data): void
    {
        $this->access->ensureIn($actor, WorkerAccess::SET_WAGES, $project);

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah ditutup, jadi kasbon baru tidak bisa diajukan.');
        }

        if ($data->requestedOn->isAfter(today())) {
            throw new BusinessRuleViolation('Tanggal pengajuan belum lewat.');
        }

        $isOnCrew = ProjectWorker::query()->whereBelongsTo($project)->where('worker_id', $data->workerId)->during($data->requestedOn, today())->exists();

        if (! $isOnCrew) {
            throw new BusinessRuleViolation('Pekerja ini tidak terdaftar di proyek ini pada tanggal pengajuan.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Project $project, CashAdvanceData $data): array
    {
        return [
            'worker_id' => $data->workerId,
            'amount' => $data->amount,
            'purpose' => $data->purpose,
            'requested_on' => $data->requestedOn,
            'pay_on' => $this->payday($project, $data->requestedOn),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function describe(CashAdvance $advance): array
    {
        return [
            'worker' => $advance->loadMissing('worker')->worker->auditLabel(),
            'amount' => (string) $advance->amount,
            'reason' => $advance->purpose,
            'requested_on' => $advance->requested_on->toDateString(),
        ];
    }
}
