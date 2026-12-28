<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Contracts\StockRecorder;
use App\Modules\Procurement\Events\GoodsReceiptCancelled;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Takes a final receipt back. The goods leave the stock again and the purchase waits for them anew.
 * A cash purchase and its receipt are one event, so that purchase is cancelled as well.
 */
final class CancelGoodsReceipt
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly StockRecorder $stock,
        private readonly PostGoodsReceipt $post,
    ) {}

    public function handle(User $actor, GoodsReceipt $receipt, string $reason): void
    {
        DB::transaction(function () use ($actor, $receipt, $reason): void {
            $order = PurchaseOrder::query()->with('project', 'items.requisitionItem')->lockForUpdate()->findOrFail($receipt->purchase_order_id);
            $receipt = GoodsReceipt::query()->with('items')->lockForUpdate()->findOrFail($receipt->id);

            if (! $this->access->allows($actor, 'inventory.approve', $order->project)) {
                throw new AuthorizationException;
            }

            if ($receipt->status !== GoodsReceiptStatus::Final) {
                throw new BusinessRuleViolation('Penerimaan ini belum masuk stok atau sudah dibatalkan.');
            }

            foreach ($receipt->items as $line) {
                $ordered = $order->items->findOrFail($line->purchase_order_item_id);
                $ordered->forceFill(['received_quantity' => (string) BigDecimal::of($ordered->received_quantity)->minus($line->base_quantity)])->save();
            }

            $this->stock->reverse($actor, $receipt);
            event(new GoodsReceiptCancelled($actor, $order->project, array_values($receipt->items->modelKeys()), $reason));
            $receipt->update(['status' => GoodsReceiptStatus::Cancelled]);
            $receipt->recordAudit('voided', note: $reason);

            if ($order->type === PurchaseOrderType::Direct) {
                $this->post->setStatus($order, PurchaseOrderStatus::Cancelled);
                $order->recordAudit('voided', note: $reason);
            } else {
                $this->post->updateOrder($order);
            }
        }, attempts: 3);
    }
}
