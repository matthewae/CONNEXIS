<?php

namespace App\Modules\Material\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Inventory\Contracts\LedgerFilter;
use App\Modules\Inventory\Contracts\StockLedger;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use Illuminate\Database\Query\Builder;

/**
 * The stock book for a client: volumes and dates. It never asks for a value, a vendor, or a note.
 */
final class ExternalLedger
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly WarehouseDirectory $warehouses,
    ) {}

    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $this->ledger->volumes(new LedgerFilter(
            warehouseIds: $this->warehouses->ofProject($project),
            from: $filter->from->toDateString(),
            until: $filter->until->toDateString(),
            search: $filter->search,
            categoryId: $filter->categoryId,
        ));
    }
}
