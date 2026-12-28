<?php

namespace App\Modules\Procurement\Contracts;

use Carbon\CarbonInterface;

/**
 * An approved request for equipment that still has to be delivered.
 */
final readonly class RequestedUnits
{
    /**
     * @param  int  $lineId  the requested item within the request
     * @param  int  $count  pieces that nobody has ordered, rented, or sent yet
     */
    public function __construct(
        public int $lineId,
        public int $requisitionId,
        public string $number,
        public string $purpose,
        public CarbonInterface $neededOn,
        public int $itemId,
        public int $count,
        public ?string $notes,
    ) {}
}
