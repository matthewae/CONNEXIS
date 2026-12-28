<?php

namespace App\Modules\Workforce;

use Illuminate\Support\Carbon;

/**
 * What someone asks for in a cash advance.
 */
final readonly class CashAdvanceData
{
    public function __construct(
        public int $workerId,
        public string $amount,
        public string $purpose,
        public Carbon $requestedOn,
    ) {}
}
