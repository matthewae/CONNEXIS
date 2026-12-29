<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Audit\AuditTrail;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\Queries\EquipmentRates;
use App\Modules\Equipment\Queries\UsageSheet;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UsageChange;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageWindow;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores what the units of a project did on one day. The cost of owned units follows at once.
 */
final class RecordUsage
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly UnitLock $lock,
        private readonly UsageWindow $window,
        private readonly EquipmentRates $rates,
        private readonly UsageSheet $sheet,
        private readonly UsageCosts $costs,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  list<UsageChange>  $changes
     * @return int units whose record changed
     */
    public function handle(User $actor, Project $project, Carbon $date, array $changes): int
    {
        if (! $this->access->holds($actor, EquipmentAccess::MANAGE, $project) && ! $this->access->holds($actor, EquipmentAccess::APPROVE, $project)) {
            throw new AuthorizationException;
        }

        if ($date->isAfter(today())) {
            throw new BusinessRuleViolation('Pemakaian untuk hari yang belum tiba tidak bisa diisi.');
        }

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah ditutup, jadi pemakaian alatnya tidak bisa diubah.');
        }

        if (! $this->window->isOpenFor($actor, $project, $date)) {
            throw new BusinessRuleViolation('Tanggal ini sudah melewati batas perubahan. Minta Manajer Proyek yang mengubahnya.');
        }

        return DB::transaction(function () use ($actor, $project, $date, $changes): int {
            $units = $this->lock($project, $date, $changes);
            $usages = EquipmentUsage::query()->whereIn('equipment_unit_id', $units->modelKeys())->where('used_on', $date)->get();
            $rates = $this->rates->on($date, array_values($units->pluck('item_id')->unique()->all()), $project);
            $inRepair = $this->sheet->inRepair($date, array_values($units->modelKeys()));
            $changed = 0;

            foreach ($changes as $change) {
                $unit = $units->findOrFail($change->unitId);
                $own = $usages->first(fn (EquipmentUsage $usage): bool => $usage->equipment_unit_id === $unit->id && $usage->project_id === $project->id);
                $stored = $own?->entry();

                if ($change->after === null ? $stored === null : $change->after->equals($stored)) {
                    continue;
                }

                if ($change->before === null ? $stored !== null : ! $change->before->equals($stored)) {
                    throw new BusinessRuleViolation("Pemakaian {$unit->auditLabel()} baru saja disimpan orang lain. Muat ulang halaman ini, lalu periksa isinya.");
                }

                if ($change->after?->state->isWorking() === true && isset($inRepair[$unit->id])) {
                    throw new BusinessRuleViolation("{$unit->auditLabel()} sedang diperbaiki pada tanggal itu. Pilih Rusak, atau catat dulu tanggal selesai diperbaikinya.");
                }

                $basis = $unit->ownership === Ownership::Owned ? $own->rate_basis ?? ($rates[$unit->item_id] ?? null)?->rate_basis : $unit->rentalItem?->rate_basis;
                $this->ensurePossible($unit, $change->after, $usages->where('equipment_unit_id', $unit->id)->where('project_id', '!=', $project->id), $basis);
                $this->ensureRentNotRecorded($unit, $date, $own?->hours, $change->after?->hours, $basis);

                $this->store($actor, $project, $date, $unit, $own, $change->after, $rates);
                $changed++;
            }

            return $changed;
        }, attempts: 3);
    }

    /**
     * Movements lock the same rows, so a unit cannot leave while its usage is being stored.
     *
     * @param  list<UsageChange>  $changes
     * @return Collection<int, EquipmentUnit>
     */
    private function lock(Project $project, Carbon $date, array $changes): Collection
    {
        $ids = array_map(fn (UsageChange $change): int => $change->unitId, $changes);
        $units = $this->lock->handle($ids);
        $present = EquipmentStay::overlapping(EquipmentStay::query(), $date, $date)->whereBelongsTo($project)->whereIn('equipment_unit_id', $ids)->pluck('equipment_unit_id');

        if ($present->unique()->count() !== count($ids)) {
            throw new BusinessRuleViolation('Salah satu alat tidak ada di proyek ini pada tanggal itu. Muat ulang halaman ini.');
        }

        return $units;
    }

    /**
     * @param  Collection<int, EquipmentUsage>  $elsewhere  of the same day in other projects
     */
    private function ensurePossible(EquipmentUnit $unit, ?UsageEntry $entry, Collection $elsewhere, ?RateBasis $basis): void
    {
        if ($entry === null || ! $entry->state->isWorking()) {
            return;
        }

        if ($basis === RateBasis::Hour && $entry->hours === null) {
            throw new BusinessRuleViolation("{$unit->auditLabel()} dihitung per jam. Isi jam pakainya.");
        }

        $days = BigDecimal::sum($entry->state->days(), ...$elsewhere->map(fn (EquipmentUsage $usage): string => $usage->state->days())->values());
        $hours = BigDecimal::sum($entry->hours ?? '0', ...$elsewhere->map(fn (EquipmentUsage $usage): string => $usage->hours ?? '0')->values());

        if ($days->isGreaterThan(1) || $hours->isGreaterThan(24)) {
            throw new BusinessRuleViolation("{$unit->auditLabel()} sudah tercatat dipakai di proyek lain pada hari yang sama. Jumlahnya tidak bisa lebih dari satu hari.");
        }
    }

    /**
     * Rent by the hour was calculated from these hours.
     */
    private function ensureRentNotRecorded(EquipmentUnit $unit, Carbon $date, ?string $before, ?string $after, ?RateBasis $basis): void
    {
        $line = $unit->rentalItem;

        if ($line !== null && $basis === RateBasis::Hour && $before !== $after && $line->charged_until?->gte($date) === true) {
            throw new BusinessRuleViolation("Biaya sewa {$unit->auditLabel()} sudah dicatat sampai {$line->charged_until->translatedFormat('j F Y')}. Batalkan dulu catatan biaya itu sebelum mengubah jam pakainya.");
        }
    }

    /**
     * @param  array<int, EquipmentRate>  $rates
     */
    private function store(User $actor, Project $project, Carbon $date, EquipmentUnit $unit, ?EquipmentUsage $own, ?UsageEntry $entry, array $rates): void
    {
        $before = $own?->entry();

        if ($entry === null && $own !== null) {
            $this->costs->remove($actor, $own);
            $own->delete();
        }

        if ($entry !== null) {
            $own ??= new EquipmentUsage(['equipment_unit_id' => $unit->id, 'project_id' => $project->id, 'used_on' => $date, 'created_by' => $actor->id]);
            $own->fill(['state' => $entry->state, 'hours' => $entry->hours, 'notes' => $entry->notes])->save();
            $this->costs->refresh($actor, $own->setRelation('unit', $unit)->setRelation('project', $project), $rates[$unit->item_id] ?? null);
        }

        if ($before !== null) {
            $this->audit->record(
                $entry === null ? 'deleted' : 'updated',
                'equipment_usage',
                $own->id,
                "{$unit->auditLabel()}, {$date->translatedFormat('j M Y')}",
                $this->describe($before),
                $entry === null ? [] : $this->describe($entry),
                $project->id,
                visibleWith: EquipmentAccess::VIEW,
            );
        }
    }

    /**
     * @return array{usage: string, notes?: string}
     */
    private function describe(UsageEntry $entry): array
    {
        return array_filter(['usage' => $entry->describe(), 'notes' => $entry->notes]);
    }
}
