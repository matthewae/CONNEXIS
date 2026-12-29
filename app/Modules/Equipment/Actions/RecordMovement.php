<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentMovementItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records what happens to units that are at one place: a project, or the store of the company.
 */
final class RecordMovement
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly UnitLock $lock,
        private readonly MovementWriter $writer,
        private readonly RequestFulfilment $requests,
    ) {}

    /**
     * @param  ?Project  $place  where the units are now, null for the store of the company
     * @param  array{moved_on: Carbon, to_project_id?: ?int, requisition_id?: ?int, handed_by?: ?string, received_by?: ?string, due_on?: ?Carbon, notes?: ?string}  $data
     * @param  non-empty-list<array{unit_id: int, condition: ?UnitCondition, notes: ?string}>  $lines
     */
    public function handle(User $actor, MovementType $type, ?Project $place, array $data, array $lines): EquipmentMovement
    {
        if ($type === MovementType::Register) {
            throw new AuthorizationException;
        }

        $this->access->ensure($actor, $type->permission(), $place);
        $destination = $type === MovementType::Transfer ? $this->destination($actor, $place, $data['to_project_id'] ?? null) : $place;

        if ($data['moved_on']->isAfter(today())) {
            throw new BusinessRuleViolation('Tanggalnya tidak bisa setelah hari ini.');
        }

        if ($type->needsReason() && blank($data['notes'] ?? null)) {
            throw new BusinessRuleViolation('Tulis alasan atau keterangannya dulu.');
        }

        if ($type === MovementType::Issue && blank($data['received_by'] ?? null)) {
            throw new BusinessRuleViolation('Tulis siapa yang menerima alatnya.');
        }

        if ($type === MovementType::Issue && $place !== null && ! $place->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan. Alatnya hanya bisa dipindahkan atau dikembalikan.');
        }

        return DB::transaction(function () use ($actor, $type, $place, $destination, $data, $lines): EquipmentMovement {
            $units = $this->lock($lines);
            $this->ensurePossible($type, $place, $destination, $data['moved_on'], $units);

            $movement = $this->writer->open($actor, $type, $place, $destination, $data['moved_on'], [
                'handed_by' => $data['handed_by'] ?? null,
                'received_by' => $data['received_by'] ?? null,
                'due_on' => $type === MovementType::Issue ? $data['due_on'] ?? null : null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $unit = $units->findOrFail($line['unit_id']);
                $this->writer->move($movement, $unit, ($type->asksCondition() ? $line['condition'] : null) ?? $unit->condition, $line['notes']);
            }

            if ($destination !== null && ($data['requisition_id'] ?? null) !== null) {
                $this->fulfil($movement, $destination, $data['requisition_id'], $units);
            }

            return $movement;
        }, attempts: 3);
    }

    /**
     * Equipment may be sent to any open project that the user works with, and always back to the store.
     */
    private function destination(User $actor, ?Project $place, ?int $projectId): ?Project
    {
        $destination = $projectId === null ? null : Project::query()->find($projectId);

        if ($projectId !== null && ($destination === null || ! $this->access->holds($actor, EquipmentAccess::VIEW, $destination))) {
            throw new BusinessRuleViolation('Pilih proyek tujuan yang ada di daftar.');
        }

        if ($destination?->id === $place?->id) {
            throw new BusinessRuleViolation('Pilih tujuan yang berbeda dengan tempat alatnya sekarang.');
        }

        if ($destination !== null && ! $destination->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek tujuan sudah selesai atau dibatalkan.');
        }

        return $destination;
    }

    /**
     * @param  non-empty-list<array{unit_id: int}>  $lines
     * @return Collection<int, EquipmentUnit>
     */
    private function lock(array $lines): Collection
    {
        $ids = array_values(array_unique(array_column($lines, 'unit_id')));
        $units = $this->lock->handle($ids);

        if ($units->count() !== count($ids) || count($ids) !== count($lines)) {
            throw new BusinessRuleViolation('Salah satu alat sudah tidak ada di daftar. Muat ulang halaman ini.');
        }

        return $units;
    }

    /**
     * @param  Collection<int, EquipmentUnit>  $units
     */
    private function ensurePossible(MovementType $type, ?Project $place, ?Project $destination, Carbon $on, Collection $units): void
    {
        $latest = EquipmentMovementItem::query()
            ->join('equipment_movements', 'equipment_movements.id', '=', 'equipment_movement_items.equipment_movement_id')
            ->whereIn('equipment_unit_id', $units->modelKeys())
            ->whereNull('equipment_movements.cancelled_at')
            ->groupBy('equipment_unit_id')
            ->selectRaw('equipment_unit_id, MAX(moved_on) as latest')
            ->pluck('latest', 'equipment_unit_id');

        foreach ($units as $unit) {
            $name = $unit->auditLabel();

            if ($unit->project_id !== $place?->id || ! in_array($unit->status, $type->startsFrom(), true)) {
                throw new BusinessRuleViolation("{$name} sekarang berstatus {$this->describe($unit)}, jadi tidak bisa dicatat di sini. Muat ulang halaman ini.");
            }

            if (! $type->allowsOwnershipOf($unit)) {
                throw new BusinessRuleViolation($unit->ownership === Ownership::Rented
                    ? "{$name} adalah alat sewa. Kembalikan ke vendornya, bukan dipindahkan atau dihapus."
                    : "{$name} milik perusahaan, jadi tidak dikembalikan ke vendor.");
            }

            if ($type === MovementType::Issue && $unit->condition === UnitCondition::HeavyDamage) {
                throw new BusinessRuleViolation("{$name} rusak berat. Perbaiki dulu sebelum diserahkan.");
            }

            if ($latest->has($unit->id) && $on->lt(Carbon::parse($latest[$unit->id]))) {
                throw new BusinessRuleViolation("Catatan terakhir {$name} bertanggal ".Carbon::parse($latest[$unit->id])->translatedFormat('j F Y').'. Tanggal yang baru tidak bisa lebih awal.');
            }
        }

        if ($place !== null && (! $type->keepsUnitOnSite() || $destination?->id !== $place->id)) {
            $this->ensureNothingUsedLater($place, $on, $units);
            $this->ensureNoRentRecorded($units, fn (Carbon $until): bool => $until->gt($on));
        }

        if ($type === MovementType::Found) {
            $this->ensureNoRentRecorded($units, fn (Carbon $until): bool => $until->gte($on));
        }
    }

    /**
     * Usage after the day of departure would then belong to a unit that was gone.
     *
     * @param  Collection<int, EquipmentUnit>  $units
     */
    private function ensureNothingUsedLater(Project $place, Carbon $on, Collection $units): void
    {
        $usage = EquipmentUsage::query()->whereBelongsTo($place)->whereIn('equipment_unit_id', $units->modelKeys())->where('used_on', '>', $on)->with('unit.item')->latest('used_on')->first();

        if ($usage !== null) {
            throw new BusinessRuleViolation("Pemakaian {$usage->unit->auditLabel()} sudah dicatat sampai {$usage->used_on->translatedFormat('j F Y')}. Pilih tanggal itu atau sesudahnya, atau kosongkan dulu pemakaiannya.");
        }
    }

    /**
     * Rent is counted from the days on site, so those days cannot change after it was recorded.
     *
     * @param  Collection<int, EquipmentUnit>  $units
     * @param  callable(Carbon): bool  $isAffected  receives the last day of which the rent was recorded
     */
    private function ensureNoRentRecorded(Collection $units, callable $isAffected): void
    {
        foreach ($units as $unit) {
            $until = $unit->rentalItem?->charged_until;

            if ($until !== null && $isAffected($until)) {
                throw new BusinessRuleViolation("Biaya sewa {$unit->auditLabel()} sudah dicatat sampai {$until->translatedFormat('j F Y')}. Pilih tanggal sesudahnya, atau batalkan dulu catatan biaya itu.");
            }
        }
    }

    private function describe(EquipmentUnit $unit): string
    {
        $place = $unit->project_id === null ? 'gudang perusahaan' : 'proyek '.$unit->loadMissing('project')->project?->name;

        return $unit->status->isActive() ? "{$unit->status->label()} di {$place}" : $unit->status->label();
    }

    /**
     * Units that were sent count for the request, as far as it still asks for them.
     *
     * @param  Collection<int, EquipmentUnit>  $units
     */
    private function fulfil(EquipmentMovement $movement, Project $destination, int $requisitionId, Collection $units): void
    {
        $sent = $units->countBy('item_id');
        $counts = [];

        foreach ($this->requests->open($destination) as $request) {
            if ($request->requisitionId === $requisitionId && $sent->has($request->itemId)) {
                $counts[$request->lineId] = min($request->count, $sent[$request->itemId]);
            }
        }

        if ($counts === []) {
            throw new BusinessRuleViolation('Permintaan yang dipilih tidak meminta alat ini, atau sudah lengkap. Pilih permintaan lain, atau kosongkan.');
        }

        $this->requests->plan($movement, $destination, $counts);
        $this->requests->deliver($movement, $destination, $counts);
    }
}
