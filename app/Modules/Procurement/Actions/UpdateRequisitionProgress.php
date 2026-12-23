<?php

namespace App\Modules\Procurement\Actions;

use App\Modules\Procurement\LineProgress;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Queries\RequisitionProgress;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;

/**
 * Brings the status of requests up to date after something was ordered, received, closed, or cancelled.
 * Call it inside the transaction of that change.
 */
final class UpdateRequisitionProgress
{
    public function __construct(private readonly RequisitionProgress $progress) {}

    /**
     * @param  iterable<int>  $requisitionIds
     */
    public function handle(iterable $requisitionIds): void
    {
        $requisitions = Requisition::query()
            ->whereKey(collect($requisitionIds)->unique()->values()->all())
            ->whereIn('status', [RequisitionStatus::Approved, RequisitionStatus::Purchasing, RequisitionStatus::Completed])
            ->orderBy('id')
            ->lockForUpdate()
            ->with('items')
            ->get();

        foreach ($requisitions as $requisition) {
            $progress = $this->progress->of($requisition->items);

            foreach ($requisition->items as $item) {
                if ($item->status !== RequisitionItemStatus::Closed) {
                    $item->update(['status' => $progress[$item->id]->isFulfilled() ? RequisitionItemStatus::Fulfilled : RequisitionItemStatus::Open]);
                }
            }

            $requisition->update(['status' => match (true) {
                $requisition->items->doesntContain('status', RequisitionItemStatus::Open) => RequisitionStatus::Completed,
                collect($progress)->contains(fn (LineProgress $line): bool => $line->ordered->isPositive()) => RequisitionStatus::Purchasing,
                default => RequisitionStatus::Approved,
            }]);
        }
    }
}
