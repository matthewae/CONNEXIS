<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\Queries\RequisitionProgress;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Everything that can happen to a stored request. Each change locks the request first.
 */
final class ChangeRequisition
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ApprovalAuthority $authority,
        private readonly SubmitForApproval $submit,
        private readonly RequisitionProgress $progress,
        private readonly UpdateRequisitionProgress $updateProgress,
    ) {}

    public function submit(User $actor, Requisition $requisition): void
    {
        DB::transaction(function () use ($actor, $requisition): void {
            $requisition = $this->lock($actor, $requisition);

            if (! $requisition->status->isEditable()) {
                throw new BusinessRuleViolation('Permintaan ini sudah diajukan atau sudah selesai diproses.');
            }

            // Approvers start from what was asked, and lower it where needed.
            $requisition->items->each(fn (RequisitionItem $item) => $item->update(['approved_quantity' => $item->quantity]));
            $this->submit->handle($actor, $requisition);
            $requisition->update(['status' => RequisitionStatus::Pending]);
        });
    }

    /**
     * The approver changes how much may be bought, before approving.
     *
     * @param  array<int, string>  $quantities  per line, in the unit of the request
     */
    public function adjustQuantities(User $actor, Requisition $requisition, array $quantities): void
    {
        DB::transaction(function () use ($actor, $requisition, $quantities): void {
            $requisition = Requisition::query()->with('items.item', 'items.unit')->lockForUpdate()->findOrFail($requisition->id);
            $request = ApprovalRequest::query()->whereMorphedTo('approvable', $requisition)->where('status', ApprovalStatus::Pending)->with('project')->first();

            if ($request === null) {
                throw new BusinessRuleViolation('Jumlah hanya bisa disesuaikan selama permintaan menunggu persetujuan.');
            }

            if (! $this->authority->canDecide($actor, $request)) {
                throw new AuthorizationException;
            }

            $before = $after = [];

            foreach ($requisition->items as $item) {
                $quantity = $quantities[$item->id] ?? $item->approved_quantity;

                if (BigDecimal::of($quantity)->isGreaterThan($item->quantity)) {
                    throw new BusinessRuleViolation("Jumlah {$item->item->name} yang disetujui tidak bisa melebihi yang diminta.");
                }

                if (! BigDecimal::of($quantity)->isEqualTo($item->approved_quantity ?? '0')) {
                    $before[] = $this->describe($item, (string) $item->approved_quantity);
                    $after[] = $this->describe($item, $quantity);
                    $item->update(['approved_quantity' => $quantity]);
                }
            }

            if ($requisition->items->every(fn (RequisitionItem $item): bool => $item->approvedBase()->isZero())) {
                throw new BusinessRuleViolation('Semua jumlah nol. Tolak saja permintaannya, dan tulis alasannya.');
            }

            if ($after !== []) {
                $requisition->recordAudit('quantities_adjusted', ['approved_lines' => $before], ['approved_lines' => $after]);
            }
        });
    }

    /**
     * The rest of one item is no longer needed.
     */
    public function closeLine(User $actor, Requisition $requisition, int $lineId, string $reason): void
    {
        DB::transaction(function () use ($actor, $requisition, $lineId, $reason): void {
            $requisition = $this->lock($actor, $requisition, 'procurement.requests.manage', 'procurement.orders.manage');
            $line = $requisition->items->firstWhere('id', $lineId) ?? abort(404);

            if (! $requisition->status->isPurchasable() || $line->status !== RequisitionItemStatus::Open) {
                throw new BusinessRuleViolation('Barang ini sudah lengkap atau sudah ditutup.');
            }

            if ($this->progress->of(collect([$line]))[$line->id]->isOnItsWay()) {
                throw new BusinessRuleViolation('Masih ada PO untuk barang ini yang belum datang. Tutup atau batalkan PO-nya dulu.');
            }

            $line->update(['status' => RequisitionItemStatus::Closed]);
            $requisition->recordAudit('line_closed', after: ['lines' => [$line->loadMissing('item')->item->name]], note: $reason);
            $this->updateProgress->handle([$requisition->id]);
        });
    }

    public function cancel(User $actor, Requisition $requisition, string $reason): void
    {
        DB::transaction(function () use ($actor, $requisition, $reason): void {
            $requisition = $this->lock($actor, $requisition);

            if (! $requisition->status->isEditable() && $requisition->status !== RequisitionStatus::Approved) {
                throw new BusinessRuleViolation($requisition->status === RequisitionStatus::Pending
                    ? 'Tarik pengajuannya dulu sebelum membatalkan permintaan.'
                    : 'Permintaan ini sudah dibelanjakan, jadi tidak bisa dibatalkan. Tutup barang yang tidak jadi dibeli satu per satu.');
            }

            $requisition->update(['status' => RequisitionStatus::Cancelled]);
            $requisition->recordAudit('voided', note: $reason);
        });
    }

    private function lock(User $actor, Requisition $requisition, string ...$permissions): Requisition
    {
        $locked = Requisition::query()->with('project', 'items')->lockForUpdate()->findOrFail($requisition->id);
        $permissions = $permissions ?: ['procurement.requests.manage'];

        if (! array_any($permissions, fn (string $permission): bool => $this->access->allows($actor, $permission, $locked->project))) {
            throw new AuthorizationException;
        }

        return $locked;
    }

    private function describe(RequisitionItem $item, string $quantity): string
    {
        return "{$item->item->name}: ".IndonesianNumber::format($quantity)." {$item->unit->symbol}";
    }
}
