<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentMovementItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes back a movement that was recorded by mistake, as long as nothing else happened to its units.
 */
final class CancelMovement
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly UnitLock $lock,
        private readonly MovementWriter $writer,
        private readonly RequestFulfilment $requests,
        private readonly ReceiveRental $rentals,
    ) {}

    public function handle(User $actor, EquipmentMovement $movement, string $reason): void
    {
        $this->access->ensure($actor, EquipmentAccess::APPROVE, $movement->loadMissing('project')->project_id === null ? null : $movement->project);

        DB::transaction(function () use ($actor, $movement, $reason): void {
            $units = $this->unitsOf($movement);
            $movement->refresh();

            if ($units->contains(fn (EquipmentUnit $unit): bool => $unit->goods_receipt_item_id !== null) && $movement->type === MovementType::Register) {
                throw new BusinessRuleViolation('Alat ini masuk lewat pembelian. Batalkan penerimaan barangnya, lalu alatnya ikut batal.');
            }

            $this->undo($actor, $movement, $units, $reason);
        }, attempts: 3);
    }

    /**
     * The receipt of these units is cancelled. The caller has checked the permission for that.
     *
     * @param  list<int>  $receiptItemIds
     */
    public function forReceipt(User $actor, array $receiptItemIds, string $reason): void
    {
        $movements = EquipmentMovement::query()
            ->whereNull('cancelled_at')
            ->where('type', MovementType::Register)
            ->whereHas('items.unit', fn (Builder $query) => $query->whereIn('goods_receipt_item_id', $receiptItemIds))
            ->orderBy('id')
            ->get();

        foreach ($movements as $movement) {
            $this->undo($actor, $movement, $this->unitsOf($movement), $reason);
        }
    }

    /**
     * @param  Collection<int, EquipmentUnit>  $units
     */
    private function undo(User $actor, EquipmentMovement $movement, Collection $units, string $reason): void
    {
        if ($movement->isCancelled()) {
            throw new BusinessRuleViolation('Catatan ini sudah dibatalkan.');
        }

        $newer = EquipmentMovementItem::query()
            ->whereIn('equipment_unit_id', $units->modelKeys())
            ->where('equipment_movement_id', '>', $movement->id)
            ->whereRelation('movement', 'cancelled_at', null)
            ->with('unit.item', 'movement')
            ->first();

        if ($newer !== null) {
            throw new BusinessRuleViolation("{$newer->unit->auditLabel()} sudah punya catatan yang lebih baru, yaitu {$newer->movement->number}. Batalkan yang terbaru dulu.");
        }

        if ($movement->to_project_id !== null && ($movement->from_project_id !== $movement->to_project_id || $movement->type === MovementType::Found)) {
            $usage = EquipmentUsage::query()
                ->where('project_id', $movement->to_project_id)
                ->whereIn('equipment_unit_id', $units->modelKeys())
                ->where('used_on', '>=', $movement->moved_on)
                ->with('unit.item')
                ->first();

            if ($usage !== null) {
                throw new BusinessRuleViolation("Pemakaian {$usage->unit->auditLabel()} sudah dicatat pada {$usage->used_on->translatedFormat('j F Y')}. Kosongkan dulu pemakaiannya.");
            }
        }

        $this->ensureRentUnaffected($movement, $units);

        if ($movement->type === MovementType::Register && $units->contains(fn (EquipmentUnit $unit): bool => $unit->equipment_rental_item_id !== null)) {
            $this->rentals->takeBack($actor, $movement, $units, $reason);
        }

        if ($movement->type === MovementType::Transfer && $movement->to_project_id !== null) {
            $this->requests->plan($movement, $movement->loadMissing('project')->project, []);
        }

        $this->writer->undo($actor, $movement, $reason);
    }

    /**
     * @return Collection<int, EquipmentUnit>
     */
    private function unitsOf(EquipmentMovement $movement): Collection
    {
        return $this->lock->handle(array_values($movement->items()->pluck('equipment_unit_id')->all()));
    }

    /**
     * Taking back an arrival or a departure changes the days on site from which rent was counted.
     *
     * @param  Collection<int, EquipmentUnit>  $units
     */
    private function ensureRentUnaffected(EquipmentMovement $movement, Collection $units): void
    {
        foreach ($units->whereNotNull('equipment_rental_item_id') as $unit) {
            $line = $unit->rentalItem;

            if ($line === null || ! $line->rental->status->isOpen()) {
                throw new BusinessRuleViolation("Sewa {$unit->auditLabel()} sudah ditutup, jadi catatan ini tidak bisa dibatalkan lagi.");
            }

            $until = $line->charged_until;
            $isAffected = $until !== null && match ($movement->type) {
                MovementType::Register, MovementType::Found => $until->gte($movement->moved_on),
                MovementType::Lost, MovementType::ReturnToVendor => $until->gt($movement->moved_on),
                default => false,
            };

            if ($isAffected) {
                throw new BusinessRuleViolation("Biaya sewa {$unit->auditLabel()} sudah dicatat sampai {$until->translatedFormat('j F Y')}. Batalkan dulu catatan biaya itu.");
            }
        }
    }
}
