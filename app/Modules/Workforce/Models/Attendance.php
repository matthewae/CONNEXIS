<?php

namespace App\Modules\Workforce\Models;

use App\Core\Projects\Models\Project;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One worker on one day in one project. Only AttendanceWriter creates and changes these rows, and the
 * sheet of the day keeps their history.
 *
 * @property int $id
 * @property int $attendance_sheet_id
 * @property int $project_id
 * @property int $worker_id
 * @property Carbon $work_date
 * @property WorkerClass $worker_class as it was on that day
 * @property int $position_id as it was on that day
 * @property AttendanceStatus $status
 * @property string $day_fraction
 * @property ?string $checked_in_at
 * @property ?string $checked_out_at
 * @property ?string $note
 * @property ?int $payslip_id the payslip that pays this day. The day cannot change any more.
 * @property-read Project $project
 * @property-read Worker $worker
 */
#[Fillable(['attendance_sheet_id', 'project_id', 'worker_id', 'work_date', 'worker_class', 'position_id', 'status', 'day_fraction', 'checked_in_at', 'checked_out_at', 'note', 'payslip_id'])]
class Attendance extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'worker_class' => WorkerClass::class,
            'status' => AttendanceStatus::class,
            'day_fraction' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function entry(): AttendanceEntry
    {
        return new AttendanceEntry($this->status, $this->checked_in_at, $this->checked_out_at, $this->note);
    }
}
