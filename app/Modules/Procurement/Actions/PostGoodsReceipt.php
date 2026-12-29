<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Catalog\ItemTracking;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Inventory\Contracts\StockReceipt;
use App\Modules\Inventory\Contracts\StockReceiptLine;
use App\Modules\Inventory\Contracts\StockRecorder;
use App\Modules\Procurement\Events\GoodsReceived;
use App\Modules\Procurement\Events\ReceivedUnits;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\LineCosts;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Lets a receipt take effect: the goods enter the stock with their cost, units that are followed one by
 * one are announced to whoever keeps them, and the purchase and its requests move on. The caller has
 * checked permissions and locked the purchase.
 */
final class PostGoodsReceipt
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StockRecorder $stock,
        private readonly UpdateRequisitionProgress $updateProgress,
    ) {}

    public function handle(User $actor, GoodsReceipt $receipt, PurchaseOrder $order): void
    {
        $order->load('items.item.unit', 'items.unit', 'items.requisitionItem');
        $costs = LineCosts::of($order, (bool) $this->settings->get('procurement.tax.in_cost', on: $order->ordered_on));
        $entering = [];
        $units = [];

        foreach ($receipt->items()->with('item')->get() as $line) {
            $ordered = $order->items->find($line->purchase_order_item_id) ?? throw new BusinessRuleViolation('Isi pembelian ini sudah berubah. Catat penerimaannya dari awal.');
            $this->ensureOutstanding($ordered, $line->base_quantity);

            $value = $this->worth($costs[$ordered->id], $ordered, BigDecimal::of($ordered->received_quantity)->plus($line->base_quantity))
                ->minus($this->worth($costs[$ordered->id], $ordered, BigDecimal::of($ordered->received_quantity)));
            $line->update(['total_cost' => (string) $value]);
            $ordered->forceFill(['received_quantity' => (string) BigDecimal::of($ordered->received_quantity)->plus($line->base_quantity)])->save();

            if (BigDecimal::of($line->base_quantity)->isPositive()) {
                if ($line->item->tracking === ItemTracking::Quantity) {
                    $entering[] = new StockReceiptLine($line->item_id, $line->base_quantity, (string) $value);
                } else {
                    $units[] = new ReceivedUnits($line->id, $line->item_id, $line->base_quantity, (string) $value);
                }
            }
        }

        $receipt->update(['status' => GoodsReceiptStatus::Final]);
        $this->stock->receive($actor, $receipt, new StockReceipt($order->project, $receipt->warehouse_id, $receipt->number, $receipt->received_on, $order->vendor_id, $entering));

        if ($units !== []) {
            event(new GoodsReceived($actor, $order->project, $receipt->number, $receipt->received_on, $units));
        }

        $this->updateOrder($order);
    }

    /**
     * @param  PurchaseOrder  $order  with the received quantities as they are now
     */
    public function updateOrder(PurchaseOrder $order): void
    {
        $this->setStatus($order, match (true) {
            $order->items->every(fn (PurchaseOrderItem $line): bool => $line->outstandingBase()->isZero()) => PurchaseOrderStatus::Received,
            $order->items->contains(fn (PurchaseOrderItem $line): bool => BigDecimal::of($line->received_quantity)->isPositive()) => PurchaseOrderStatus::PartiallyReceived,
            default => PurchaseOrderStatus::Approved,
        });
    }

    public function setStatus(PurchaseOrder $order, PurchaseOrderStatus $status): void
    {
        $order->update(['status' => $status]);
        $this->updateProgress->handle($order->items->map(fn (PurchaseOrderItem $line): int => (int) $line->requisitionItem?->requisition_id));
    }

    public function ensureOutstanding(PurchaseOrderItem $ordered, BigDecimal|string $baseQuantity): void
    {
        $outstanding = $ordered->outstandingBase();

        if (BigDecimal::of($baseQuantity)->isGreaterThan($outstanding)) {
            $rest = IndonesianNumber::format($ordered->inPurchaseUnit($outstanding));

            throw new BusinessRuleViolation("{$ordered->item->name} yang belum datang tinggal {$rest} {$ordered->unit->symbol}. Kelebihannya tidak bisa diterima tanpa PO baru.");
        }
    }

    /**
     * Cost of everything received up to a quantity. Taking the difference of two totals keeps the
     * deliveries together equal to the cost of the line, whatever is rounded in between.
     */
    private function worth(BigDecimal $cost, PurchaseOrderItem $line, BigDecimal $received): BigDecimal
    {
        return $cost->multipliedBy($received)->dividedBy($line->base_quantity, 2, RoundingMode::HalfUp);
    }
}
