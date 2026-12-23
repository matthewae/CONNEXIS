<?php

namespace App\Modules\Procurement\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;

final class ApplyApproval
{
    public function handle(ApprovalCompleted $event): void
    {
        $subject = $event->request->approvable;
        $status = $event->request->status;

        if ($subject instanceof Requisition) {
            $subject->update(['status' => match ($status) {
                ApprovalStatus::Approved => RequisitionStatus::Approved,
                ApprovalStatus::Rejected => RequisitionStatus::Rejected,
                ApprovalStatus::Withdrawn, ApprovalStatus::Pending => RequisitionStatus::Draft,
            }]);

            if ($status === ApprovalStatus::Approved) {
                $subject->items
                    ->filter(fn (RequisitionItem $item): bool => $item->approvedBase()->isZero())
                    ->each(fn (RequisitionItem $item) => $item->update(['status' => RequisitionItemStatus::Closed]));
            }
        }

        if ($subject instanceof PurchaseOrder) {
            $subject->update(['status' => match ($status) {
                ApprovalStatus::Approved => PurchaseOrderStatus::Approved,
                ApprovalStatus::Rejected => PurchaseOrderStatus::Rejected,
                ApprovalStatus::Withdrawn, ApprovalStatus::Pending => PurchaseOrderStatus::Draft,
            }]);
        }
    }
}
