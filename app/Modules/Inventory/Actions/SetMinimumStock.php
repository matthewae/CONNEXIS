<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Access\AccessControl;
use App\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;

final class SetMinimumStock
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * @param  string|null  $minimum  in the base unit, or null to stop watching this item
     */
    public function handle(User $actor, StockBalance $balance, ?string $minimum): void
    {
        $warehouse = $balance->loadMissing('warehouse.project', 'item')->warehouse;

        if (! $this->access->allows($actor, 'inventory.manage', $warehouse->project)) {
            throw new AuthorizationException;
        }

        $before = $balance->minimum_quantity;
        $balance->update(['minimum_quantity' => $minimum]);

        if ($before !== $balance->refresh()->minimum_quantity) {
            $this->remember($warehouse, $balance, $before);
        }
    }

    private function remember(Warehouse $warehouse, StockBalance $balance, ?string $before): void
    {
        $warehouse->recordAudit('minimum_changed', ['minimum_quantity' => $before], ['item' => $balance->item->name, 'minimum_quantity' => $balance->minimum_quantity]);
    }
}
