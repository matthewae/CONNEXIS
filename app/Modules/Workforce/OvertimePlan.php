<?php

namespace App\Modules\Workforce;

/**
 * What people stay for, and until when at the latest.
 */
final readonly class OvertimePlan
{
    /**
     * @param  string  $until  as "18:00"
     */
    public function __construct(public string $purpose, public string $until) {}
}
