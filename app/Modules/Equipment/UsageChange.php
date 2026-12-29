<?php

namespace App\Modules\Equipment;

/**
 * One row of the usage page. "Before" is what the page showed, so that nobody overwrites what someone
 * else saved in the meantime.
 */
final readonly class UsageChange
{
    /**
     * @param  ?UsageEntry  $after  null to remove the record of that day
     */
    public function __construct(
        public int $unitId,
        public ?UsageEntry $before,
        public ?UsageEntry $after,
    ) {}
}
