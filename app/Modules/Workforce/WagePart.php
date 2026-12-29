<?php

namespace App\Modules\Workforce;

/**
 * Some minutes that are paid at one hourly rate and one multiple of it.
 */
final readonly class WagePart
{
    public function __construct(
        public string $description,
        public int $minutes,
        public string $hourlyRate,
        public string $multiplier = '1',
    ) {}
}
