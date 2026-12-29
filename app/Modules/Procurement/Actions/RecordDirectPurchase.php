<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Catalog\Models\Vendor;
use App\Core\Documents\Actions\ManageAttachments;
use App\Core\Documents\AttachmentKind;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records a purchase that was paid in cash at a shop. The goods are there already, so the purchase
 * and its receipt are stored together, without approval but up to an amount the company sets.
 */
final class RecordDirectPurchase
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly DocumentNumberer $numberer,
        private readonly Settings $settings,
        private readonly WarehouseDirectory $warehouses,
        private readonly WritePurchase $write,
        private readonly PostGoodsReceipt $post,
        private readonly ManageAttachments $attachments,
    ) {}

    /**
     * @param  array{vendor_id: int, ordered_on: string, warehouse_id: ?int, tax_mode: TaxMode, discount_amount: string}  $data
     * @param  non-empty-list<array{requisition_item_id: ?int, item_id: ?int, unit_id: int, quantity: string, unit_price: string, discount_rate: string, notes: ?string}>  $lines
     */
    public function handle(User $actor, Project $project, array $data, array $lines, ?UploadedFile $receiptFile): PurchaseOrder
    {
        if (! $this->access->allows($actor, 'procurement.orders.manage', $project) || ! $this->access->allows($actor, 'internal-prices.view', $project)) {
            throw new AuthorizationException;
        }

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan, jadi tidak menerima pembelian baru.');
        }

        $boughtOn = Carbon::parse($data['ordered_on']);

        if ($receiptFile === null && $this->settings->get('procurement.receipt.required', on: $boughtOn)) {
            throw new BusinessRuleViolation('Lampirkan foto bon atau nota dulu.');
        }

        if (! Vendor::query()->whereKey($data['vendor_id'])->where('is_active', true)->exists()) {
            throw new BusinessRuleViolation('Vendor ini tidak aktif. Pilih vendor lain.');
        }

        return DB::transaction(function () use ($actor, $project, $data, $lines, $receiptFile, $boughtOn): PurchaseOrder {
            $warehouseId = $this->warehouses->resolve($actor, $project, $data['warehouse_id']);
            unset($data['warehouse_id']);

            $order = $this->write->handle(new PurchaseOrder([
                'number' => $this->numberer->next(PurchaseOrderType::Direct->numberCode(), $project, $boughtOn),
                'type' => PurchaseOrderType::Direct,
                'project_id' => $project->id,
                'status' => PurchaseOrderStatus::Approved,
                'created_by' => $actor->id,
            ]), $project, $data, $lines);
            $this->ensureWithinLimit($order, $project, $boughtOn);

            $receipt = GoodsReceipt::query()->create([
                'number' => $this->numberer->next(SaveGoodsReceipt::NUMBER_CODE, $project, $boughtOn),
                'purchase_order_id' => $order->id,
                'project_id' => $project->id,
                'warehouse_id' => $warehouseId,
                'received_on' => $boughtOn,
                'status' => GoodsReceiptStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $receipt->items()->createMany($order->items()->get()->map(fn (PurchaseOrderItem $line): array => [
                'purchase_order_item_id' => $line->id,
                'item_id' => $line->item_id,
                'quantity' => $line->quantity,
                'base_quantity' => $line->base_quantity,
                'rejected_quantity' => '0',
            ])->all());
            $this->post->handle($actor, $receipt, $order);

            // Last, because a file cannot be rolled back: whatever fails above leaves nothing behind.
            if ($receiptFile !== null) {
                $this->attachments->add($actor, $order, AttachmentKind::Receipt, $receiptFile);
            }

            return $order;
        }, attempts: 3);
    }

    private function ensureWithinLimit(PurchaseOrder $order, Project $project, Carbon $on): void
    {
        $limit = (string) $this->settings->get('procurement.direct.limit', $project, $on);

        if (BigDecimal::of($order->grand_total)->isGreaterThan($limit)) {
            throw new BusinessRuleViolation('Beli tunai paling banyak '.IndonesianNumber::rupiah($limit).' sekali belanja, sedangkan ini '.IndonesianNumber::rupiah($order->grand_total).'. Pakai PO supaya disetujui dulu.');
        }
    }
}
