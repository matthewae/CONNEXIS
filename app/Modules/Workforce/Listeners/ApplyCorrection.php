<?php

namespace App\Modules\Workforce\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Workforce\Actions\AttendanceWriter;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\AttendanceCorrectionLine;

/**
 * Changes the attendance in the same transaction as the decision, so a correction is never approved
 * without taking effect.
 */
final class ApplyCorrection
{
    public function __construct(private readonly AttendanceWriter $writer) {}

    public function handle(ApprovalCompleted $event): void
    {
        $correction = $event->request->approvable;

        if (! $correction instanceof AttendanceCorrection) {
            return;
        }

        $correction->update(['status' => $event->request->status]);

        if ($event->request->status === ApprovalStatus::Approved) {
            $this->writer->write(
                $correction->loadMissing('requester')->requester,
                $correction->project,
                $correction->work_date,
                array_values($correction->lines->map(fn (AttendanceCorrectionLine $line): AttendanceChange => new AttendanceChange($line->worker_id, $line->entryBefore(), $line->entryAfter()))->all()),
                'corrected',
                $correction->reason,
            );
        }
    }
}
