<?php

namespace App\Modules\Material\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Inventory\Contracts\LedgerFilter;
use App\Modules\Inventory\Contracts\StockLedger;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use Illuminate\Database\Query\Builder;

/**
 * The stock book for the company: also vendors, sources, and values.
 */
final class InternalLedger
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly WarehouseDirectory $warehouses,
    ) {}

    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $this->ledger->details(new LedgerFilter(
            warehouseIds: $this->warehouses->ofProject($project),
            from: $filter->from->toDateString(),
            until: $filter->until->toDateString(),
            search: $filter->search,
            categoryId: $filter->categoryId,
        ));
    }
}
