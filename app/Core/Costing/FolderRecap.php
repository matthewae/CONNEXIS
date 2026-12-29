<?php

namespace App\Core\Costing;

final readonly class FolderRecap
{
    /**
     * @param  array<string, string>  $modules  names of the modules that cost anything, per key
     * @param  list<FolderRecapLine>  $lines  one per project
     * @param  array<string, CostTotals>  $perModule  of all projects together
     * @param  list<string>  $timings
     */
    public function __construct(
        public array $modules,
        public array $lines,
        public array $perModule,
        public CostTotals $totals,
        public array $timings,
    ) {}
}
