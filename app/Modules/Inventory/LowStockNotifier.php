<?php

namespace App\Modules\Inventory;

use App\Core\Access\PermissionHolders;
use App\Core\Notifications\UserNotice;
use App\Core\Support\IndonesianNumber;
use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the people who manage a warehouse that an item has just reached its minimum.
 */
final class LowStockNotifier
{
    public function __construct(private readonly PermissionHolders $holders) {}

    public function notify(StockBalance $balance): void
    {
        $project = $balance->loadMissing('warehouse.project')->warehouse->project;
        $quantity = IndonesianNumber::format($balance->quantity)." {$balance->item->unit->symbol}";
        $minimum = IndonesianNumber::format($balance->minimum_quantity ?? '0');
        $notice = new UserNotice(
            "Stok {$balance->item->name} tinggal {$quantity}",
            "Batas paling sedikit di {$balance->warehouse->name} adalah {$minimum}.",
            $project === null ? route('home', absolute: false) : route('inventory.stock.index', ['project' => $project, 'gudang' => $balance->warehouse_id], absolute: false),
        );
        $people = $this->holders->of('inventory.manage', $project);

        DB::afterCommit(fn () => Notification::send($people, $notice));
    }
}
