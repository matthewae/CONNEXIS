<?php

use App\Modules\Equipment\EquipmentModule;
use App\Modules\Inventory\InventoryModule;
use App\Modules\Logistics\LogisticsModule;
use App\Modules\Material\MaterialModule;
use App\Modules\Procurement\ProcurementModule;
use App\Modules\Workforce\WorkforceModule;

return [

    /*
    |--------------------------------------------------------------------------
    | Installed Modules
    |--------------------------------------------------------------------------
    |
    | Adding a class here installs the module. Which modules are active is
    | stored in the database and changed from the Modul menu and the page
    | of each project.
    |
    */

    'installed' => [
        MaterialModule::class,
        WorkforceModule::class,
        EquipmentModule::class,
        LogisticsModule::class,
        ProcurementModule::class,
        InventoryModule::class,
    ],

];
