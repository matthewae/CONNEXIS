<?php

namespace App\Modules\Procurement\Queries;

use App\Modules\Procurement\LineProgress;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds up what was ordered and received for requested items.
 *
 * An order counts from the moment it is drafted, so that two people cannot plan the same quantity.
 * Of a closed order only what arrived counts, and the rest may be ordered again.
 */
final class RequisitionProgress
{
    /**
     * @param  Collection<int, RequisitionItem>  $items
     * @param  int|null  $exceptOrderId  an order that is being edited
     * @return array<int, LineProgress> per requisition item
     */
    public function of(Collection $items, ?int $exceptOrderId = null): array
    {
        $finished = array_column(PurchaseOrderStatus::finished(), 'value');
        $totals = DB::table('purchase_order_items')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('requisition_item_id', $items->pluck('id'))
            ->when($exceptOrderId, fn ($query) => $query->where('purchase_orders.id', '!=', $exceptOrderId))
            ->groupBy('requisition_item_id')
            ->select('requisition_item_id')
            ->selectRaw('SUM(CASE WHEN purchase_orders.status IN (?, ?) THEN received_quantity ELSE base_quantity END) as ordered', $finished)
            ->selectRaw('SUM(received_quantity) as received')
            ->get()
            ->keyBy('requisition_item_id');

        return $items->mapWithKeys(fn (RequisitionItem $item): array => [$item->id => new LineProgress(
            $item->approvedBase(),
            self::decimal($totals->get($item->id)->ordered ?? 0),
            self::decimal($totals->get($item->id)->received ?? 0),
        )])->all();
    }

    private static function decimal(string|int|float $sum): BigDecimal
    {
        return BigDecimal::of((string) $sum)->toScale(4, RoundingMode::HalfUp);
    }
}
