<?php

namespace App\Core\Catalog\Livewire;

use App\Core\Catalog\Actions\SaveItem;
use App\Core\Catalog\ItemKind;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\ItemUnitConversion;
use App\Core\Catalog\Models\Unit;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ItemForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?Item $item = null;

    public string $code = '';

    public string $name = '';

    public string $item_category_id = '';

    public string $unit_id = '';

    public string $tracking = ItemTracking::Quantity->value;

    public string $specification = '';

    public bool $is_active = true;

    /** @var list<array{unit_id: string, factor: string}> */
    public array $conversions = [];

    public function mount(?Item $item = null): void
    {
        $this->authorize('catalog.manage');

        if (! $item?->exists) {
            return;
        }

        $this->item = $item;
        $this->fill([
            'code' => $item->code,
            'name' => $item->name,
            'item_category_id' => (string) $item->item_category_id,
            'unit_id' => (string) $item->unit_id,
            'tracking' => $item->tracking->value,
            'specification' => (string) $item->specification,
            'is_active' => $item->is_active,
            'conversions' => array_values($item->conversions->map(fn (ItemUnitConversion $conversion): array => [
                'unit_id' => (string) $conversion->unit_id,
                'factor' => IndonesianNumber::format($conversion->factor),
            ])->all()),
        ]);
    }

    public function addConversion(): void
    {
        $this->conversions[] = ['unit_id' => '', 'factor' => ''];
    }

    public function removeConversion(int $index): void
    {
        unset($this->conversions[$index]);
        $this->conversions = array_values($this->conversions);
        $this->resetValidation();
    }

    public function save(SaveItem $save): void
    {
        $this->authorize('catalog.manage');

        $data = $this->validate([
            'code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\-\/]+$/', Rule::unique('items')->ignore($this->item)],
            'name' => ['required', 'string', 'max:150'],
            'item_category_id' => ['required', Rule::exists('item_categories', 'id')],
            'unit_id' => ['required', Rule::exists('units', 'id')],
            'tracking' => ['required', Rule::enum(ItemTracking::class)],
            'specification' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'conversions' => ['array', 'max:10'],
            'conversions.*.unit_id' => ['required', 'distinct', 'different:unit_id', Rule::exists('units', 'id')],
            'conversions.*.factor' => ['required', new IndonesianDecimal(max: '99999999', decimals: 4, exclusiveMin: true)],
        ], [
            'code.regex' => 'Kode hanya boleh berisi huruf, angka, titik, garis miring, dan tanda hubung.',
            'conversions.*.unit_id.distinct' => 'Satuan ini sudah ada di daftar.',
            'conversions.*.unit_id.different' => 'Pilih satuan yang berbeda dari satuan dasar.',
        ], [
            'code' => 'kode', 'name' => 'nama barang', 'item_category_id' => 'kategori', 'unit_id' => 'satuan dasar',
            'conversions.*.unit_id' => 'satuan', 'conversions.*.factor' => 'isi',
        ]);

        $item = $save->handle($this->item, [
            'code' => $data['code'] === '' ? null : mb_strtoupper($data['code']),
            'name' => $data['name'],
            'item_category_id' => (int) $data['item_category_id'],
            'unit_id' => (int) $data['unit_id'],
            'tracking' => $data['tracking'],
            'specification' => $data['specification'] === '' ? null : $data['specification'],
            'is_active' => $data['is_active'],
        ], collect($this->conversions)->mapWithKeys(fn (array $row): array => [(int) $row['unit_id'] => (string) IndonesianNumber::parse($row['factor'])])->all());

        session()->flash('toast', "{$item->name} disimpan.");
        $this->redirectRoute('catalog.show', $item);
    }

    public function render(): View
    {
        return view('catalog.item-form', [
            'kinds' => ItemKind::cases(),
            'categories' => ItemCategory::query()->orderBy('name')->get()->groupBy(fn (ItemCategory $category): string => $category->kind->value),
            'units' => Unit::query()->orderBy('symbol')->get(),
            'trackingOptions' => ItemTracking::cases(),
        ])->title($this->item === null ? 'Tambah barang' : "Ubah {$this->item->name}");
    }
}
