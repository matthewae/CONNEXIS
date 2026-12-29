<?php

namespace App\Core\Catalog\Actions;

use App\Core\Catalog\Events\ItemCountingChanging;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\ItemUnitConversion;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use Illuminate\Support\Facades\DB;

final class SaveItem
{
    public function __construct(private readonly DocumentNumberer $numberer) {}

    /**
     * @param  array{code: ?string, name: string, item_category_id: int, unit_id: int, tracking: string, specification: ?string, is_active: bool}  $data
     * @param  array<int, string>  $conversions  factor per unit
     */
    public function handle(?Item $item, array $data, array $conversions): Item
    {
        if (isset($conversions[$data['unit_id']])) {
            throw new BusinessRuleViolation('Satuan beli harus berbeda dari satuan dasar.');
        }

        return DB::transaction(function () use ($item, $data, $conversions): Item {
            $item ??= new Item;

            if ($item->exists && $item->unit_id !== $data['unit_id'] && $item->prices()->exists()) {
                throw new BusinessRuleViolation('Satuan dasar tidak bisa diganti karena barang ini sudah memiliki harga. Buat barang baru dengan satuan yang benar.');
            }

            $countsDifferently = $item->exists && ($item->unit_id !== $data['unit_id'] || $item->tracking->value !== $data['tracking']);

            if ($countsDifferently) {
                ItemCountingChanging::dispatch($item);
            }

            $data['code'] ??= $item->code ?? $this->newCode($data['item_category_id']);
            $item->fill($data)->save();
            $this->saveConversions($item, $conversions);

            return $item;
        });
    }

    private function newCode(int $categoryId): string
    {
        $prefix = ItemCategory::query()->findOrFail($categoryId)->kind->codePrefix();

        do {
            $code = $this->numberer->nextCode($prefix);
        } while (Item::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * @param  array<int, string>  $conversions
     */
    private function saveConversions(Item $item, array $conversions): void
    {
        $before = $this->describe($item);

        $item->conversions()->whereNotIn('unit_id', array_keys($conversions))->delete();

        foreach ($conversions as $unitId => $factor) {
            $item->conversions()->updateOrCreate(['unit_id' => $unitId], ['factor' => $factor]);
        }

        $after = $this->describe($item);

        if ($before !== $after) {
            $item->recordAudit('updated', ['conversions' => $before], ['conversions' => $after]);
        }
    }

    /**
     * @return list<string>
     */
    private function describe(Item $item): array
    {
        $base = $item->unit()->value('symbol');

        return array_values($item->conversions()->with('unit')->orderBy('unit_id')->get()
            ->map(fn (ItemUnitConversion $conversion): string => "1 {$conversion->unit->symbol} = ".IndonesianNumber::format($conversion->factor)." {$base}")
            ->all());
    }
}
