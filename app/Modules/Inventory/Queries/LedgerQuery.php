<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Contracts\LedgerFilter;
use App\Modules\Inventory\Contracts\StockLedger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Remaining stock is added up by the database from every movement, so it stays right when a
 * transaction gets an earlier date.
 */
final class LedgerQuery implements StockLedger
{
    public function volumes(LedgerFilter $filter): Builder
    {
        return $this->rows($filter, []);
    }

    public function details(LedgerFilter $filter): Builder
    {
        return $this->rows($filter, ['warehouse_id', 'type', 'vendor_id', 'reference_number', 'source_type', 'source_id', 'description', 'value', 'reverses_id'])
            ->leftJoin('vendors', 'vendors.id', '=', 'book.vendor_id')
            ->addSelect(
                'book.warehouse_id', 'book.type', 'book.reference_number', 'book.source_type', 'book.source_id', 'book.description', 'book.value', 'book.reverses_id',
                'book.remaining_value', 'vendors.name as vendor_name',
            );
    }

    /**
     * @param  list<string>  $details  columns of the movement that only the company may read
     */
    private function rows(LedgerFilter $filter, array $details): Builder
    {
        $words = array_filter(explode(' ', trim($filter->search)), fn (string $word): bool => $word !== '');

        $book = DB::table('stock_movements')
            ->whereIn('warehouse_id', $filter->warehouseIds)
            ->when($filter->itemId, fn (Builder $query, int $itemId) => $query->where('item_id', $itemId))
            ->select('id', 'item_id', 'occurred_on', 'quantity_in', 'quantity_out', ...$details)
            ->selectRaw('SUM(quantity_in - quantity_out) OVER (PARTITION BY item_id ORDER BY occurred_on, id) as remaining')
            ->when($details !== [], fn (Builder $query) => $query->selectRaw('SUM(CASE WHEN quantity_in > 0 THEN value ELSE -value END) OVER (PARTITION BY item_id ORDER BY occurred_on, id) as remaining_value'));

        return DB::query()
            ->fromSub($book, 'book')
            ->join('items', 'items.id', '=', 'book.item_id')
            ->join('units', 'units.id', '=', 'items.unit_id')
            ->when($filter->categoryId, fn (Builder $query, int $categoryId) => $query->where('items.item_category_id', $categoryId))
            ->when($filter->from, fn (Builder $query, string $from) => $query->whereDate('book.occurred_on', '>=', $from))
            ->when($filter->until, fn (Builder $query, string $until) => $query->whereDate('book.occurred_on', '<=', $until))
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $like = '%'.addcslashes($word, '%_\\').'%';
                    $query->where(fn (Builder $query) => $query->whereLike('items.name', $like)->orWhereLike('items.code', $like));
                }
            })
            ->select(
                'book.id', 'book.item_id', 'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol',
                'book.occurred_on', 'book.quantity_in', 'book.quantity_out', 'book.remaining',
            )
            ->orderBy('items.name')
            ->orderBy('book.item_id')
            ->orderBy('book.occurred_on')
            ->orderBy('book.id');
    }
}
