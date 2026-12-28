<?php

namespace App\Modules\Workforce\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Workforce\Actions\PayrollWriter;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\PayrollStatus;

/**
 * Approved wages become a cost of the project in the same transaction as the decision. Otherwise the
 * days and the cash advances are free again, so that they can be calculated once more.
 */
final class ApplyPayrollDecision
{
    public function __construct(private readonly PayrollWriter $writer) {}

    public function handle(ApprovalCompleted $event): void
    {
        $period = $event->request->approvable;

        if (! $period instanceof PayrollPeriod) {
            return;
        }

        if ($event->request->status === ApprovalStatus::Approved) {
            $this->writer->recordCosts($event->request->actions()->with('user')->latest('id')->firstOrFail()->user, $period);
        } else {
            $this->writer->withdraw($period);
        }

        $period->update(['status' => PayrollStatus::fromApproval($event->request->status)]);
    }
}
