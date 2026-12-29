<?php

namespace App\Modules\Workforce\Listeners;

use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\OvertimeStatus;

final class ApplyOvertimeDecision
{
    public function handle(ApprovalCompleted $event): void
    {
        $assignment = $event->request->approvable;

        if ($assignment instanceof OvertimeAssignment) {
            $assignment->update(['status' => OvertimeStatus::fromApproval($event->request->status)]);
        }
    }
}
