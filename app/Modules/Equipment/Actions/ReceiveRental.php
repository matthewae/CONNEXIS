<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rented equipment arrives. Each piece becomes a unit of its own, and its rent starts that day.
 */
final class ReceiveRental
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly MovementWriter $writer,
        private readonly RequestFulfilment $requests,
        private readonly ChargeRental $charge,
    ) {}

    /**
     * @param  array{moved_on: Carbon, handed_by: ?string, received_by: ?string, notes: ?string}  $data
     * @param  non-empty-list<array{line_id: int, serial_number: ?string, condition: UnitCondition}>  $arrivals  one per unit
     */
    public function handle(User $actor, EquipmentRental $rental, array $data, array $arrivals): EquipmentMovement
    {
        return DB::transaction(function () use ($actor, $rental, $data, $arrivals): EquipmentMovement {
            $rental = EquipmentRental::query()->with('project')->lockForUpdate()->findOrFail($rental->id);
            $this->access->ensure($actor, EquipmentAccess::MANAGE, $rental->project);

            if (! $rental->status->isOpen()) {
                throw new BusinessRuleViolation('Sewa ini belum disetujui atau sudah selesai.');
            }

            if ($data['moved_on']->isAfter(today())) {
                throw new BusinessRuleViolation('Tanggalnya tidak bisa setelah hari ini.');
            }

            $lines = $rental->items()->lockForUpdate()->with('item')->withCount('units')->get();
            $counts = array_count_values(array_column($arrivals, 'line_id'));

            foreach ($counts as $lineId => $count) {
                $this->ensureExpected($lines->findOrFail($lineId), $count, $data['moved_on']);
            }

            $movement = $this->writer->register($actor, $rental->project, $data['moved_on'], Ownership::Rented, array_map(fn (array $arrival): array => [
                'item_id' => $lines->findOrFail($arrival['line_id'])->item_id,
                'equipment_rental_item_id' => $arrival['line_id'],
                'serial_number' => $arrival['serial_number'],
                'condition' => $arrival['condition'],
            ], $arrivals), ['handed_by' => $data['handed_by'], 'received_by' => $data['received_by'], 'notes' => $data['notes'] ?? "Dari sewa {$rental->number}"]);

            $rental->update(['status' => RentalStatus::Running]);
            $this->requests->deliver($rental, $rental->project, $this->requested($lines, $counts));
            $this->charge->mobilization($actor, $rental, $movement);

            return $movement;
        }, attempts: 3);
    }

    /**
     * The arrival was a mistake. The caller has locked the units, checked that no rent was
     * recorded since, and takes the movement back.
     *
     * @param  Collection<int, EquipmentUnit>  $units
     */
    public function takeBack(User $actor, EquipmentMovement $movement, Collection $units, string $reason): void
    {
        $rentalId = EquipmentRentalItem::query()->whereKey($units->pluck('equipment_rental_item_id')->first())->value('equipment_rental_id');
        $rental = EquipmentRental::query()->with('project')->lockForUpdate()->findOrFail($rentalId);
        $lines = $rental->items()->lockForUpdate()->with('item')->withCount('units')->get();
        $counts = $units->countBy('equipment_rental_item_id')->all();

        foreach ($rental->charges()->where('equipment_movement_id', $movement->id)->whereNull('cancelled_at')->get() as $charge) {
            $this->charge->void($actor, $rental, $charge, $reason);
        }

        $this->requests->deliver($rental, $rental->project, array_map(fn (int $count): int => -$count, $this->requested($lines, $counts)));

        if ((int) $lines->sum('units_count') === $units->count()) {
            $rental->update(['status' => RentalStatus::Approved]);
        }
    }

    private function ensureExpected(EquipmentRentalItem $line, int $count, Carbon $on): void
    {
        $expected = $line->quantity - (int) $line->getAttribute('units_count');

        if ($count > $expected) {
            throw new BusinessRuleViolation($expected > 0
                ? "{$line->item->name} yang belum datang tinggal {$expected} unit."
                : "{$line->item->name} sudah datang semua.");
        }

        if ($line->charged_until?->gte($on) === true) {
            throw new BusinessRuleViolation("Biaya sewa {$line->item->name} sudah dicatat sampai {$line->charged_until->translatedFormat('j F Y')}. Pilih tanggal sesudahnya, atau batalkan dulu catatan biaya itu.");
        }
    }

    /**
     * @param  Collection<int, EquipmentRentalItem>  $lines
     * @param  array<int, int>  $counts  per line of the rental
     * @return array<int, int> per requested item
     */
    private function requested(Collection $lines, array $counts): array
    {
        $requested = [];

        foreach ($counts as $lineId => $count) {
            $requestedId = $lines->findOrFail($lineId)->requisition_item_id;

            if ($requestedId !== null) {
                $requested[$requestedId] = ($requested[$requestedId] ?? 0) + $count;
            }
        }

        return $requested;
    }
}
