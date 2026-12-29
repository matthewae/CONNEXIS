<?php

namespace App\Modules\Equipment;

use App\Modules\Equipment\Models\EquipmentRentalItem;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * The rent of one line that is not in the project costs yet, as the calendar or the hour meter shows it.
 */
final readonly class RentalProposal
{
    /**
     * @param  Carbon  $until  the last day that can be charged now
     * @param  string  $quantity  periods of all units together, in the basis of the rate
     * @param  list<array{code: string, days: int, hours: string}>  $units  how the quantity came about
     */
    public function __construct(
        public EquipmentRentalItem $line,
        public Carbon $from,
        public Carbon $until,
        public string $quantity,
        public array $units,
    ) {}

    public function isDue(): bool
    {
        return $this->until->gte($this->from) && (BigDecimal::of($this->quantity)->isPositive() || $this->days() > 0);
    }

    public function days(): int
    {
        return array_sum(array_column($this->units, 'days'));
    }
}
