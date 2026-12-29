<?php

namespace App\Core\Catalog;

use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemUnitConversion;
use App\Core\Support\IndonesianNumber;
use Illuminate\Database\Eloquent\Builder;

/**
 * The catalog in the form that the item picker of a transaction form needs. It never contains prices.
 */
final class ItemOptions
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{id: int, code: string, name: string, detail: string, group: string, units: list<array{id: int, symbol: string, factor: string}>}> per item
     */
    public function only(array $ids): array
    {
        return Item::query()->whereKey($ids)->with('category', 'unit', 'conversions.unit')->get()
            ->mapWithKeys(fn (Item $item): array => [$item->id => $this->describe($item)])
            ->all();
    }

    /**
     * @param  list<int>  $alsoIds  items already on the form, which may have been switched off since
     * @return list<array{id: int, code: string, name: string, detail: string, group: string, units: list<array{id: int, symbol: string, factor: string}>}>
     */
    public function all(array $alsoIds = [], ?ItemTracking $tracking = null): array
    {
        return array_values(Item::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereKey($alsoIds))
            ->when($tracking, fn (Builder $query) => $query->where('tracking', $tracking))
            ->with('category', 'unit', 'conversions.unit')
            ->orderBy('name')
            ->get()
            ->map($this->describe(...))
            ->all());
    }

    /**
     * @return array{id: int, code: string, name: string, detail: string, group: string, units: list<array{id: int, symbol: string, factor: string}>}
     */
    private function describe(Item $item): array
    {
        return [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'detail' => (string) $item->specification,
            'group' => $item->category->name,
            'units' => [
                ['id' => $item->unit_id, 'symbol' => $item->unit->symbol, 'factor' => '1'],
                ...array_values($item->conversions->map(fn (ItemUnitConversion $conversion): array => [
                    'id' => $conversion->unit_id,
                    'symbol' => $conversion->unit->symbol,
                    'factor' => IndonesianNumber::format($conversion->factor),
                ])->all()),
            ],
        ];
    }
}
