<?php

namespace App\Modules\Workforce\Models;

use App\Modules\Workforce\AttendanceEntry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attendance_correction_id
 * @property int $worker_id
 * @property ?array{status: string, in: ?string, out: ?string, note: ?string} $before null when nothing was recorded
 * @property ?array{status: string, in: ?string, out: ?string, note: ?string} $after null to take the record away
 * @property-read Worker $worker
 */
#[Fillable(['worker_id', 'before', 'after'])]
class AttendanceCorrectionLine extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function entryBefore(): ?AttendanceEntry
    {
        return $this->before === null ? null : AttendanceEntry::fromArray($this->before);
    }

    public function entryAfter(): ?AttendanceEntry
    {
        return $this->after === null ? null : AttendanceEntry::fromArray($this->after);
    }
}
