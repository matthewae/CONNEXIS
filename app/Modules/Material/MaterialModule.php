<?php

namespace App\Modules\Material;

use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;
use App\Modules\Material\Reports\MaterialUsageReport;
use App\Modules\Material\Reports\StockBookReport;

final class MaterialModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'material';
    }

    public function name(): string
    {
        return 'Material';
    }

    public function description(): string
    {
        return 'Kebutuhan, stok, dan pemakaian material di proyek.';
    }

    public function icon(): string
    {
        return 'package';
    }

    public function dependencies(): array
    {
        return ['procurement', 'inventory'];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Buku Material', 'material.ledger', 'inventory.view', 'package'),
        ];
    }

    public function reports(): array
    {
        return [StockBookReport::class, MaterialUsageReport::class];
    }
}
