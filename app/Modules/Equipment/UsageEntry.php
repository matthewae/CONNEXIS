<?php

namespace App\Modules\Equipment;

use App\Core\Support\IndonesianNumber;
use Brick\Math\BigDecimal;

/**
 * What someone fills in for one unit on one day.
 */
final readonly class UsageEntry
{
    /**
     * @param  ?string  $hours  working hours, for example by the hour meter
     */
    public function __construct(
        public UsageState $state,
        public ?string $hours = null,
        public ?string $notes = null,
    ) {}

    /**
     * As the usage page shows and sends it, with hours such as "7,5".
     *
     * @return array{state: string, hours: ?string, notes: ?string}
     */
    public function forPage(): array
    {
        return [
            'state' => $this->state->value,
            'hours' => $this->hours === null ? null : IndonesianNumber::format($this->hours, 2),
            'notes' => $this->notes,
        ];
    }

    public function equals(?self $other): bool
    {
        return $other !== null
            && $this->state === $other->state
            && $this->notes === $other->notes
            && ($this->hours === null || $other->hours === null
                ? $this->hours === $other->hours
                : BigDecimal::of($this->hours)->isEqualTo($other->hours));
    }

    /**
     * For example "Dipakai, 7,5 jam".
     */
    public function describe(): string
    {
        return $this->state->label().($this->hours === null ? '' : ', '.IndonesianNumber::format($this->hours, 2).' jam');
    }
}
