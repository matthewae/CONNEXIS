<?php

namespace App\Modules\Equipment\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\RentalStatus;

final class ApplyRentalDecision
{
    public function handle(ApprovalCompleted $event): void
    {
        $rental = $event->request->approvable;

        if ($rental instanceof EquipmentRental) {
            $rental->update(['status' => match ($event->request->status) {
                ApprovalStatus::Approved => RentalStatus::Approved,
                ApprovalStatus::Rejected => RentalStatus::Rejected,
                ApprovalStatus::Withdrawn, ApprovalStatus::Pending => RentalStatus::Draft,
            }]);
        }
    }
}
