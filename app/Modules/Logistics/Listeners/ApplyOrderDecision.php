<?php

namespace App\Modules\Logistics\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\TransportStatus;

final class ApplyOrderDecision
{
    public function handle(ApprovalCompleted $event): void
    {
        $order = $event->request->approvable;

        if ($order instanceof TransportOrder) {
            $order->update(['status' => match ($event->request->status) {
                ApprovalStatus::Approved => TransportStatus::Approved,
                ApprovalStatus::Rejected => TransportStatus::Rejected,
                ApprovalStatus::Withdrawn, ApprovalStatus::Pending => TransportStatus::Draft,
            }]);
        }
    }
}
