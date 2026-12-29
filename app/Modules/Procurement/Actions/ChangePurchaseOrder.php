<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Everything that can happen to a stored order, except receiving goods. Each change locks the order first.
 */
final class ChangePurchaseOrder
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly SubmitForApproval $submit,
        private readonly UpdateRequisitionProgress $updateProgress,
    ) {}

    public function submit(User $actor, PurchaseOrder $order): void
    {
        DB::transaction(function () use ($actor, $order): void {
            $order = $this->lock($actor, $order);

            if (! $order->status->isEditable()) {
                throw new BusinessRuleViolation('PO ini sudah diajukan atau sudah selesai diproses.');
            }

            $this->submit->handle($actor, $order);
            $order->update(['status' => PurchaseOrderStatus::Pending]);
        });
    }

    /**
     * The quantities become available again for another order.
     */
    public function cancel(User $actor, PurchaseOrder $order, string $reason): void
    {
        DB::transaction(function () use ($actor, $order, $reason): void {
            $order = $this->lock($actor, $order);

            if (! $order->status->isEditable() && $order->status !== PurchaseOrderStatus::Approved) {
                throw new BusinessRuleViolation(match ($order->status) {
                    PurchaseOrderStatus::Pending => 'Tarik pengajuannya dulu sebelum membatalkan PO.',
                    PurchaseOrderStatus::PartiallyReceived => 'Sebagian barangnya sudah diterima. Tutup PO ini bila sisanya tidak dikirim.',
                    default => 'PO ini sudah selesai atau sudah dibatalkan.',
                });
            }

            $this->finish($order, PurchaseOrderStatus::Cancelled, 'voided', $reason);
        });
    }

    /**
     * The vendor will not deliver the rest.
     */
    public function close(User $actor, PurchaseOrder $order, string $reason): void
    {
        DB::transaction(function () use ($actor, $order, $reason): void {
            $order = $this->lock($actor, $order);

            if ($order->status !== PurchaseOrderStatus::PartiallyReceived) {
                throw new BusinessRuleViolation('Hanya PO yang barangnya sudah datang sebagian yang bisa ditutup.');
            }

            $this->finish($order, PurchaseOrderStatus::Closed, 'closed', $reason);
        });
    }

    private function finish(PurchaseOrder $order, PurchaseOrderStatus $status, string $action, string $reason): void
    {
        $order->update(['status' => $status]);
        $order->recordAudit($action, note: $reason);
        $this->updateProgress->handle($order->items()->with('requisitionItem')->get()
            ->map(fn (PurchaseOrderItem $item): int => (int) $item->requisitionItem?->requisition_id));
    }

    private function lock(User $actor, PurchaseOrder $order): PurchaseOrder
    {
        $locked = PurchaseOrder::query()->with('project')->lockForUpdate()->findOrFail($order->id);

        if (! $this->access->allows($actor, 'procurement.orders.manage', $locked->project)) {
            throw new AuthorizationException;
        }

        return $locked;
    }
}
