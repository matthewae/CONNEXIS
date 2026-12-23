<?php

namespace App\Modules\Inventory;

use App\Core\Notifications\UserNotice;
use App\Core\System\NightlyCheck;
use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Support\Facades\DB;

/**
 * Compares the balances with the movements from which they follow. A difference means that something
 * outside the application has changed the data.
 */
final class CheckBalances implements NightlyCheck
{
    /** Half of the smallest quantity that is stored, because databases add decimals in different ways. */
    private const TOLERANCE = '0.00005';

    public function run(): ?UserNotice
    {
        $moved = DB::table('stock_movements')
            ->groupBy('warehouse_id', 'item_id')
            ->selectRaw('warehouse_id, item_id, SUM(quantity_in - quantity_out) as quantity');

        $wrong = StockBalance::query()
            ->select('stock_balances.*')
            ->leftJoinSub($moved, 'moved', fn ($join) => $join
                ->on('moved.warehouse_id', '=', 'stock_balances.warehouse_id')
                ->on('moved.item_id', '=', 'stock_balances.item_id'))
            ->whereRaw('ABS(stock_balances.quantity - COALESCE(moved.quantity, 0)) > '.self::TOLERANCE)
            ->with('item', 'warehouse')
            ->orderBy('stock_balances.id')
            ->get();

        if ($wrong->isEmpty()) {
            return null;
        }

        $first = $wrong->firstOrFail();

        return new UserNotice(
            'Stok tidak cocok dengan catatannya',
            "Ada {$wrong->count()} barang yang stoknya berbeda dengan Buku Material, antara lain {$first->item->name} di {$first->warehouse->name}. Hubungi pengembang aplikasi, dan jangan ubah data langsung di database.",
            '/',
        );
    }
}
