<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Documents\Actions\ManageAttachments;
use App\Core\Documents\AttachmentKind;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores what a vendor delivered. A draft does not touch the stock until it is made final.
 */
final class SaveGoodsReceipt
{
    public const NUMBER_CODE = 'BTB';

    public function __construct(
        private readonly AccessControl $access,
        private readonly DocumentNumberer $numberer,
        private readonly Settings $settings,
        private readonly WarehouseDirectory $warehouses,
        private readonly PostGoodsReceipt $post,
        private readonly ManageAttachments $attachments,
    ) {}

    /**
     * @param  array{warehouse_id: ?int, received_on: string, delivery_note_number: ?string, notes: ?string}  $data
     * @param  non-empty-list<array{purchase_order_item_id: int, quantity: string, rejected_quantity: string, rejection_reason: ?string}>  $lines  in the unit of the purchase
     * @param  UploadedFile|null  $receiptFile  photo of the receipt of the vendor
     */
    public function handle(User $actor, PurchaseOrder $order, ?GoodsReceipt $receipt, array $data, array $lines, ?UploadedFile $receiptFile = null, bool $finalize = false): GoodsReceipt
    {
        return DB::transaction(function () use ($actor, $order, $receipt, $data, $lines, $receiptFile, $finalize): GoodsReceipt {
            $order = $this->lock($actor, $order);

            if (Carbon::parse($data['received_on'])->lt($order->ordered_on)) {
                throw new BusinessRuleViolation("Barang tidak bisa diterima sebelum tanggal PO, yaitu {$order->ordered_on->translatedFormat('j M Y')}.");
            }

            $data['warehouse_id'] = $this->warehouses->resolve($actor, $order->project, $data['warehouse_id']);

            if ($receipt === null) {
                $receipt = GoodsReceipt::query()->create([
                    ...$data,
                    'number' => $this->numberer->next(self::NUMBER_CODE, $order->project, Carbon::parse($data['received_on'])),
                    'purchase_order_id' => $order->id,
                    'project_id' => $order->project_id,
                    'status' => GoodsReceiptStatus::Draft,
                    'created_by' => $actor->id,
                ]);
            } else {
                $receipt = $this->lockDraft($order, $receipt);
                $receipt->update($data);
            }

            $this->saveLines($order, $receipt, $lines);

            if ($finalize) {
                $this->post($actor, $order, $receipt, $receiptFile !== null);
            }

            // Last, because a file cannot be rolled back: whatever fails above leaves nothing behind.
            if ($receiptFile !== null) {
                $this->attachments->add($actor, $receipt->setRelation('project', $order->project), AttachmentKind::Receipt, $receiptFile);
            }

            return $receipt;
        }, attempts: 3);
    }

    public function finalize(User $actor, GoodsReceipt $receipt): void
    {
        DB::transaction(function () use ($actor, $receipt): void {
            $order = $this->lock($actor, $receipt->order);

            $this->post($actor, $order, $this->lockDraft($order, $receipt), false);
        }, attempts: 3);
    }

    /**
     * Throw a draft away. It stays readable, but no longer waits for anyone.
     */
    public function discard(User $actor, GoodsReceipt $receipt): void
    {
        DB::transaction(function () use ($actor, $receipt): void {
            $order = $this->lock($actor, $receipt->order, mustBeReceivable: false);
            $receipt = $this->lockDraft($order, $receipt);
            $receipt->update(['status' => GoodsReceiptStatus::Cancelled]);
            $receipt->recordAudit('voided');
        }, attempts: 3);
    }

    private function post(User $actor, PurchaseOrder $order, GoodsReceipt $receipt, bool $hasNewReceipt): void
    {
        if ($this->settings->get('procurement.receipt.required', on: $receipt->received_on) && ! $hasNewReceipt && ! $receipt->setRelation('order', $order)->hasPurchaseReceipt()) {
            throw new BusinessRuleViolation('Lampirkan foto bon atau nota dulu. Penerimaan bisa disimpan tanpa bon, lalu difinalkan setelah bonnya ada.');
        }

        $this->post->handle($actor, $receipt, $order);
        $receipt->recordAudit('finalized');
    }

    /**
     * Everything that changes what was received of a purchase waits for this lock.
     */
    private function lock(User $actor, PurchaseOrder $order, bool $mustBeReceivable = true): PurchaseOrder
    {
        $order = PurchaseOrder::query()->with('project', 'items.item', 'items.unit')->lockForUpdate()->findOrFail($order->id);

        if (! $this->access->allows($actor, 'inventory.manage', $order->project)) {
            throw new AuthorizationException;
        }

        if ($mustBeReceivable && ! $order->status->isReceivable()) {
            throw new BusinessRuleViolation('Pembelian ini tidak lagi menunggu barang. Muat ulang halaman ini.');
        }

        return $order;
    }

    private function lockDraft(PurchaseOrder $order, GoodsReceipt $receipt): GoodsReceipt
    {
        $receipt = GoodsReceipt::query()->whereBelongsTo($order, 'order')->lockForUpdate()->findOrFail($receipt->id);

        if ($receipt->status !== GoodsReceiptStatus::Draft) {
            throw new BusinessRuleViolation('Penerimaan ini sudah difinalkan atau dibatalkan, jadi tidak bisa diubah.');
        }

        return $receipt;
    }

    /**
     * @param  non-empty-list<array{purchase_order_item_id: int, quantity: string, rejected_quantity: string, rejection_reason: ?string}>  $lines
     */
    private function saveLines(PurchaseOrder $order, GoodsReceipt $receipt, array $lines): void
    {
        $receipt->items()->delete();

        foreach ($lines as $line) {
            $ordered = $order->items->find($line['purchase_order_item_id']) ?? throw new BusinessRuleViolation('Salah satu barang tidak ada di pembelian ini. Muat ulang halaman ini.');
            $base = BigDecimal::of($line['quantity'])->multipliedBy($ordered->unit_factor)->toScale(4, RoundingMode::HalfUp);
            $this->post->ensureOutstanding($ordered, $base);

            $receipt->items()->create([
                ...$line,
                'item_id' => $ordered->item_id,
                'base_quantity' => (string) $base,
            ]);
        }
    }
}
