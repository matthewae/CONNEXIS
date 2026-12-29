<?php

namespace App\Modules\Logistics\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\TransportStatus;
use Illuminate\Support\Facades\DB;

final class ChangeOrder
{
    public function __construct(
        private readonly LogisticsAccess $access,
        private readonly SubmitForApproval $submit,
    ) {}

    public function submit(User $actor, TransportOrder $order): void
    {
        DB::transaction(function () use ($actor, $order): void {
            $order = TransportOrder::query()->with('project')->lockForUpdate()->findOrFail($order->id);
            $this->access->ensure($actor, LogisticsAccess::MANAGE, $order->project);
            $this->access->ensure($actor, LogisticsAccess::SEE_RATES, $order->project);

            if (! $order->status->isEditable()) {
                throw new BusinessRuleViolation('Order ini sudah diajukan atau sudah selesai diproses.');
            }

            if ($order->lines()->whereNull('rate')->exists()) {
                throw new BusinessRuleViolation('Isi tarif setiap muatan dulu.');
            }

            $this->submit->handle($actor, $order);
            $order->update(['status' => TransportStatus::Pending]);
        });
    }

    /**
     * Money that was already paid has to come back first, otherwise it would disappear with the order.
     */
    public function cancel(User $actor, TransportOrder $order, string $reason): void
    {
        DB::transaction(function () use ($actor, $order, $reason): void {
            $order = TransportOrder::query()->with('project')->lockForUpdate()->findOrFail($order->id);
            $this->access->ensure($actor, LogisticsAccess::MANAGE, $order->project);

            if (! $order->status->isEditable() && $order->status !== TransportStatus::Approved) {
                throw new BusinessRuleViolation(match ($order->status) {
                    TransportStatus::Pending => 'Tarik pengajuannya dulu sebelum membatalkan order.',
                    TransportStatus::Completed => 'Angkutannya sudah selesai. Batalkan dulu catatan volumenya.',
                    default => 'Order ini sudah dibatalkan.',
                });
            }

            if (! $order->paid()->isZero()) {
                throw new BusinessRuleViolation('Order ini sudah pernah dibayar. Catat pengembalian uangnya dulu, baru batalkan ordernya.');
            }

            $order->update(['status' => TransportStatus::Cancelled]);
            $order->recordAudit('voided', note: $reason);
        });
    }
}
