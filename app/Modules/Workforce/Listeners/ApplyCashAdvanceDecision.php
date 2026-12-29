<?php

namespace App\Modules\Workforce\Listeners;

use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;

final class ApplyCashAdvanceDecision
{
    public function handle(ApprovalCompleted $event): void
    {
        $advance = $event->request->approvable;

        if ($advance instanceof CashAdvance) {
            $advance->update(['status' => CashAdvanceStatus::fromApproval($event->request->status)]);
        }
    }
}
