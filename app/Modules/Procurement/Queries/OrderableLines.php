<?php

namespace App\Modules\Procurement\Queries;

use App\Core\Catalog\ItemOptions;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Approved items of a project that still have to be bought, in the form that the item picker needs.
 */
final class OrderableLines
{
    public function __construct(
        private readonly RequisitionProgress $progress,
        private readonly ItemOptions $catalog,
    ) {}

    /**
     * @param  int|null  $orderId  the order being edited, whose own quantities stay available
     * @return list<array{id: int, code: string, name: string, detail: string, group: string, units: list<array{id: int, symbol: string, factor: string}>, item_id: int, factor: string, requisition_id: int, remaining: string, defaults: array{unit_id: string, quantity: string}}>
     */
    public function options(Project $project, ?int $orderId = null): array
    {
        $lines = $this->lines($project, $orderId);
        $progress = $this->progress->of($lines, $orderId);
        $facts = $this->catalog->only($lines->pluck('item_id')->unique()->values()->all());
        $options = [];

        foreach ($lines as $line) {
            $remaining = $progress[$line->id]->remaining();

            if ($remaining->isZero()) {
                continue;
            }

            $quantity = $remaining->dividedBy($line->unit_factor, 4, RoundingMode::Down);
            $options[] = [
                ...$facts[$line->item_id],
                'id' => $line->id,
                'detail' => (string) ($line->notes ?? $facts[$line->item_id]['detail']),
                'group' => "{$line->requisition->number}, {$line->requisition->purpose}",
                'item_id' => $line->item_id,
                'factor' => $line->unit_factor,
                'requisition_id' => $line->requisition_id,
                'remaining' => $line->inRequestedUnit($remaining),
                'defaults' => ['unit_id' => (string) $line->unit_id, 'quantity' => IndonesianNumber::format($quantity)],
            ];
        }

        return $options;
    }

    /**
     * @return Collection<int, RequisitionItem>
     */
    private function lines(Project $project, ?int $orderId): Collection
    {
        return RequisitionItem::query()
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query
                    ->where('status', RequisitionItemStatus::Open)
                    ->whereHas('requisition', fn ($query) => $query->whereBelongsTo($project)->whereIn('status', [RequisitionStatus::Approved, RequisitionStatus::Purchasing])))
                ->when($orderId, fn ($query) => $query->orWhereRelation('orderItems', 'purchase_order_id', $orderId)))
            ->with('requisition', 'unit')
            ->orderBy('requisition_id')
            ->orderBy('id')
            ->get();
    }
}
