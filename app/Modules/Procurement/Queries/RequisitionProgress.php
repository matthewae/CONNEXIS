<?php

namespace App\Modules\Procurement\Queries;

use App\Modules\Procurement\Contracts\FulfilsRequests;
use App\Modules\Procurement\LineProgress;
use App\Modules\Procurement\Models\RequisitionFulfilment;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds up what was ordered and received for requested items, by purchase and by other modules.
 *
 * An order counts from the moment it is drafted, so that two people cannot plan the same quantity.
 * Of a closed order only what arrived counts, and the rest may be ordered again.
 */
final class RequisitionProgress
{
    /**
     * @param  Collection<int, RequisitionItem>  $items
     * @param  int|null  $exceptOrderId  an order that is being edited
     * @param  FulfilsRequests|null  $exceptSource  a document of another module that is being edited
     * @return array<int, LineProgress> per requisition item
     */
    public function of(Collection $items, ?int $exceptOrderId = null, ?FulfilsRequests $exceptSource = null): array
    {
        $finished = array_column(PurchaseOrderStatus::finished(), 'value');
        $bought = DB::table('purchase_order_items')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('requisition_item_id', $items->pluck('id'))
            ->when($exceptOrderId, fn ($query) => $query->where('purchase_orders.id', '!=', $exceptOrderId))
            ->groupBy('requisition_item_id')
            ->select('requisition_item_id')
            ->selectRaw('SUM(CASE WHEN purchase_orders.status IN (?, ?) THEN received_quantity ELSE base_quantity END) as ordered', $finished)
            ->selectRaw('SUM(received_quantity) as received')
            ->get()
            ->keyBy('requisition_item_id');
        $delivered = RequisitionFulfilment::query()
            ->whereIn('requisition_item_id', $items->pluck('id'))
            ->when($exceptSource?->exists ? $exceptSource : null, fn (Builder $query, FulfilsRequests $source) => $query
                ->whereNot(fn (Builder $query) => $query->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())))
            ->get()
            ->groupBy('requisition_item_id');

        return $items->mapWithKeys(function (RequisitionItem $item) use ($bought, $delivered): array {
            $ordered = self::decimal($bought->get($item->id)->ordered ?? 0);
            $received = self::decimal($bought->get($item->id)->received ?? 0);

            foreach ($delivered->get($item->id, []) as $fulfilment) {
                $ordered = $ordered->plus($fulfilment->planned_quantity);
                $received = $received->plus($fulfilment->fulfilled_quantity);
            }

            return [$item->id => new LineProgress($item->approvedBase(), $ordered, $received)];
        })->all();
    }

    private static function decimal(string|int|float $sum): BigDecimal
    {
        return BigDecimal::of((string) $sum)->toScale(4, RoundingMode::HalfUp);
    }
}
