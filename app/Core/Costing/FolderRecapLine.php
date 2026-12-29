<?php

namespace App\Core\Costing;

use App\Core\Projects\Models\Project;

final readonly class FolderRecapLine
{
    /**
     * @param  array<string, CostTotals>  $perModule
     * @param  list<string>  $gaps  what has no cost yet
     */
    public function __construct(
        public Project $project,
        public array $perModule,
        public CostTotals $totals,
        public array $gaps,
    ) {}
}
