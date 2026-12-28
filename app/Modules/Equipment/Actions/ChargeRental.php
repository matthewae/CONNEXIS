<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\CostLabel;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\EquipmentModule;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalCharge;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Procurement\Contracts\PurchaseTotals;
use App\Modules\Procurement\Contracts\TaxMode;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Adds rent to the costs of the project. Periods follow each other without gaps, so no day is charged
 * twice or forgotten.
 */
final class ChargeRental
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly RentalProposals $proposals,
        private readonly CostRecorder $costs,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  string  $quantity  periods to pay for, which may differ from what was counted
     */
    public function handle(User $actor, EquipmentRentalItem $line, Carbon $until, string $quantity, ?string $notes): EquipmentRentalCharge
    {
        return DB::transaction(function () use ($actor, $line, $until, $quantity, $notes): EquipmentRentalCharge {
            $rental = EquipmentRental::query()->with('project')->lockForUpdate()->findOrFail($line->equipment_rental_id);
            $line = EquipmentRentalItem::query()->with('item')->lockForUpdate()->findOrFail($line->id)->setRelation('rental', $rental);

            if (! $this->access->canCharge($actor, $rental->project)) {
                throw new AuthorizationException;
            }

            $latest = $this->proposals->for($line);

            if (! $rental->status->isOpen() || $latest === null) {
                throw new BusinessRuleViolation('Belum ada alat yang datang untuk sewa ini, atau sewanya sudah ditutup.');
            }

            if ($until->lt($latest->from) || $until->gt($latest->until)) {
                throw new BusinessRuleViolation($latest->until->lt($latest->from)
                    ? 'Biaya sewanya sudah dicatat semua sampai hari ini, atau masa sewanya sudah habis.'
                    : "Pilih tanggal antara {$latest->from->translatedFormat('j F Y')} dan {$latest->until->translatedFormat('j F Y')}.");
            }

            $proposal = $this->proposals->for($line, $until) ?? $latest;

            if (! BigDecimal::of($quantity)->isEqualTo($proposal->quantity) && blank($notes)) {
                throw new BusinessRuleViolation('Jumlahnya berbeda dengan hitungan aplikasi. Tulis alasannya dulu.');
            }

            [$amount, $cost] = $this->price($rental, $quantity, $line->rate);
            $charge = $rental->charges()->create([
                'equipment_rental_item_id' => $line->id,
                'starts_on' => $proposal->from,
                'ends_on' => $until,
                'quantity' => $quantity,
                'proposed_quantity' => $proposal->quantity,
                'amount' => $amount,
                'cost' => $cost,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);
            $line->update(['charged_until' => $until]);
            $this->costs->record($actor, $rental->project, EquipmentModule::KEY, $charge, $until, [
                new CostLine(CostLabel::of($line->item->name, $line->rate_basis->noun()), $quantity, $cost, $line->item_id),
            ]);

            return $charge;
        }, attempts: 3);
    }

    /**
     * Bringing the equipment is paid once, when the first units arrive. The caller has locked the rental.
     */
    public function mobilization(User $actor, EquipmentRental $rental, EquipmentMovement $movement): void
    {
        if (! BigDecimal::of($rental->mobilization_cost)->isPositive() || $rental->charges()->whereNull('equipment_rental_item_id')->whereNull('cancelled_at')->exists()) {
            return;
        }

        [$amount, $cost] = $this->price($rental, '1', $rental->mobilization_cost);
        $charge = $rental->charges()->create([
            'equipment_movement_id' => $movement->id,
            'starts_on' => $movement->moved_on,
            'ends_on' => $movement->moved_on,
            'quantity' => '1',
            'proposed_quantity' => '1',
            'amount' => $amount,
            'cost' => $cost,
            'created_by' => $actor->id,
        ]);
        $this->costs->record($actor, $rental->project, EquipmentModule::KEY, $charge, $movement->moved_on, [new CostLine(CostLabel::of('Mobilisasi alat', 'kali'), '1', $cost)]);
    }

    /**
     * Only the latest period of a line can be taken back, so that periods keep following each other.
     */
    public function cancel(User $actor, EquipmentRentalCharge $charge, string $reason): void
    {
        DB::transaction(function () use ($actor, $charge, $reason): void {
            $rental = EquipmentRental::query()->with('project')->lockForUpdate()->findOrFail($charge->equipment_rental_id);
            $this->access->ensure($actor, EquipmentAccess::APPROVE_RENTALS, $rental->project);
            $charge = EquipmentRentalCharge::query()->lockForUpdate()->findOrFail($charge->id);

            if ($charge->isCancelled() || $charge->equipment_rental_item_id === null) {
                throw new BusinessRuleViolation($charge->isCancelled() ? 'Biaya ini sudah dibatalkan.' : 'Biaya mobilisasi ikut batal bila kedatangan alatnya dibatalkan.');
            }

            if (! $rental->status->isOpen()) {
                throw new BusinessRuleViolation('Sewa ini sudah ditutup, jadi biayanya tidak bisa diubah lagi.');
            }

            $earlier = $rental->charges()->where('equipment_rental_item_id', $charge->equipment_rental_item_id)->whereNull('cancelled_at')->get();

            if ($earlier->last()?->id !== $charge->id) {
                throw new BusinessRuleViolation('Sudah ada periode yang lebih baru. Batalkan yang terbaru dulu.');
            }

            EquipmentRentalItem::query()->lockForUpdate()->findOrFail($charge->equipment_rental_item_id)
                ->update(['charged_until' => $earlier->slice(0, -1)->last()?->ends_on]);
            $this->void($actor, $rental, $charge, $reason);
        }, attempts: 3);
    }

    public function void(User $actor, EquipmentRental $rental, EquipmentRentalCharge $charge, string $reason): void
    {
        $charge->update(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
        $this->costs->reverse($actor, $charge, $charge->ends_on);
        $rental->recordAudit('charge_voided', ['ends_on' => $charge->ends_on->toDateString()], note: $reason);
    }

    /**
     * @return array{string, string} the amount as agreed, and what it costs with the tax that cannot be credited
     */
    private function price(EquipmentRental $rental, string $quantity, string $rate): array
    {
        $totals = PurchaseTotals::calculate([['quantity' => $quantity, 'unit_price' => $rate, 'discount_rate' => '0']], '0', $rental->tax_mode, $rental->tax_rate, $rental->tax_portion);
        $includesTax = $rental->tax_mode !== TaxMode::None && (bool) $this->settings->get('procurement.tax.in_cost', on: $rental->starts_on);

        return [$totals->subtotal, (string) BigDecimal::of($totals->grandTotal)->minus($includesTax ? '0' : $totals->taxTotal)->toScale(2)];
    }
}
