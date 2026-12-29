<?php

namespace App\Core\Costing;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;

/**
 * What a recap of all costs has to know about the costs of one module. A module without this counts its
 * costs in items of the catalog and never records them late.
 */
interface CostSource
{
    /**
     * Name and unit of a cost, from the description that the module gave it.
     *
     * @return array{name: string, unit: string}
     */
    public function label(string $description): array;

    /**
     * On which day a cost counts, when that is another day than the work itself. Clients read this too.
     */
    public function timing(): ?string;

    /**
     * What happened in the period but has no cost yet, each with what to do about it.
     *
     * @return list<string>
     */
    public function gaps(Project $project, ReportFilter $filter): array;
}
