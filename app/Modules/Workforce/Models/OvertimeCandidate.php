<?php

namespace App\Modules\Workforce\Models;

use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\OvertimeTicket;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One worker in one overtime assignment, from the draw until the hours that were worked.
 *
 * @property int $id
 * @property int $overtime_assignment_id
 * @property int $worker_id
 * @property WorkerClass $worker_class as it was on that day
 * @property string $starts_at end of the working hours of the class on that day
 * @property int $recent_count overtimes in the days before
 * @property ?int $draw_number
 * @property ?int $draw_rank
 * @property OvertimeCandidateStatus $status
 * @property ?string $note why this worker does not join
 * @property ?int $replaced_by_id
 * @property ?Carbon $responded_at
 * @property ?string $ended_at when the worker really stopped
 * @property ?int $minutes null until the hours are recorded, and 0 when the overtime did not happen
 * @property ?int $payslip_id the payslip that pays these minutes. They cannot change any more.
 * @property-read OvertimeAssignment $assignment
 * @property-read Worker $worker
 * @property-read ?OvertimeCandidate $replacement
 */
#[Fillable(['overtime_assignment_id', 'worker_id', 'worker_class', 'starts_at', 'recent_count', 'draw_number', 'draw_rank', 'status', 'note', 'replaced_by_id', 'responded_at', 'ended_at', 'minutes', 'payslip_id'])]
class OvertimeCandidate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'worker_class' => WorkerClass::class,
            'status' => OvertimeCandidateStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OvertimeAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(OvertimeAssignment::class, 'overtime_assignment_id');
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    /**
     * @return BelongsTo<OvertimeCandidate, $this>
     */
    public function replacement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    /**
     * Chosen for overtime that is planned or was worked. Someone who did not stay in the end is free again.
     *
     * @param  Builder<OvertimeCandidate>  $query
     */
    #[Scope]
    protected function engaged(Builder $query, Carbon $from, Carbon $until): void
    {
        $query->whereIn('status', OvertimeCandidateStatus::joining())
            ->where(fn (Builder $query) => $query->whereNull('minutes')->orWhere('minutes', '>', 0))
            ->whereHas('assignment', fn (Builder $query) => $query
                ->whereBetween('work_date', [$from, $until])
                ->whereNot('status', OvertimeStatus::Cancelled));
    }

    /**
     * The minutes that were worked, or those that are planned as long as nothing is recorded.
     */
    public function expectedMinutes(): int
    {
        return $this->minutes ?? max(0, ClockTime::minutesBetween($this->starts_at, $this->assignment->planned_end));
    }

    public function ticket(): ?OvertimeTicket
    {
        return $this->draw_number === null ? null : new OvertimeTicket($this->worker_id, $this->recent_count, $this->draw_number);
    }

    /**
     * For example "16.00 sampai 18.00 (2 jam)", or that the overtime did not happen.
     */
    public function describeHours(): string
    {
        return match (true) {
            $this->minutes === null => 'Belum diisi',
            $this->minutes === 0 || $this->ended_at === null => 'Tidak jadi lembur',
            default => ClockTime::write($this->starts_at).' sampai '.ClockTime::write($this->ended_at).' ('.ClockTime::duration($this->minutes).')',
        };
    }
}
