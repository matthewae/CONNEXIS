<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Ownership;
use Illuminate\Support\Facades\DB;

/**
 * Corrects what a unit is. Where it is and in what condition changes only through a movement.
 */
final class ChangeUnit
{
    public function __construct(private readonly EquipmentAccess $access) {}

    /**
     * @param  array{serial_number: ?string, description: ?string, notes: ?string}  $data
     */
    public function handle(User $actor, EquipmentUnit $unit, array $data): void
    {
        $this->access->ensure($actor, EquipmentAccess::MANAGE, $unit->loadMissing('project')->project);

        $unit->update($data);
    }

    /**
     * What the company paid for the unit. It is an internal price, so it has its own permission and history.
     */
    public function cost(User $actor, EquipmentUnit $unit, ?string $cost): void
    {
        $this->access->ensure($actor, EquipmentAccess::SET_PRICES, null);

        if ($unit->ownership !== Ownership::Owned) {
            throw new BusinessRuleViolation('Alat sewa tidak punya harga perolehan.');
        }

        DB::transaction(function () use ($unit, $cost): void {
            $before = $unit->acquisition_cost;
            $unit->update(['acquisition_cost' => $cost]);

            if ($unit->wasChanged('acquisition_cost')) {
                $unit->recordAudit('updated', ['acquisition_cost' => $this->rupiah($before)], ['acquisition_cost' => $this->rupiah($unit->acquisition_cost)], visibleWith: EquipmentAccess::SEE_PRICES);
            }
        });
    }

    private function rupiah(?string $amount): ?string
    {
        return $amount === null ? null : IndonesianNumber::rupiah($amount);
    }
}
