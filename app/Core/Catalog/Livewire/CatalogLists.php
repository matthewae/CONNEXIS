<?php

namespace App\Core\Catalog\Livewire;

use App\Core\Catalog\ItemKind;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\Unit;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The two short lists behind every item: categories and units.
 */
class CatalogLists extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $kind = '';

    public string $symbol = '';

    public function createCategory(): void
    {
        $this->openForm('category');
    }

    public function editCategory(int $id): void
    {
        $category = ItemCategory::query()->findOrFail($id);
        $this->openForm('category', $category->id, ['name' => $category->name, 'kind' => $category->kind->value]);
    }

    public function saveCategory(): void
    {
        $this->authorize('catalog.manage');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('item_categories')->ignore($this->editingId)],
            'kind' => ['required', Rule::enum(ItemKind::class)],
        ], attributes: ['kind' => 'jenis']);

        $category = $this->editingId === null ? new ItemCategory : ItemCategory::query()->findOrFail($this->editingId);
        $category->fill($data)->save();

        $this->dispatch('close-dialog', name: 'category');
        $this->toast("Kategori {$category->name} disimpan.");
    }

    public function deleteCategory(int $id): void
    {
        $this->authorize('catalog.manage');
        $category = ItemCategory::query()->findOrFail($id);
        $this->deleteUnused($category, 'Kategori ini masih dipakai barang atau aturan margin.');

        $this->toast("Kategori {$category->name} dihapus.");
    }

    public function createUnit(): void
    {
        $this->openForm('unit');
    }

    public function editUnit(int $id): void
    {
        $unit = Unit::query()->findOrFail($id);
        $this->openForm('unit', $unit->id, ['name' => $unit->name, 'symbol' => $unit->symbol]);
    }

    public function saveUnit(): void
    {
        $this->authorize('catalog.manage');

        $data = $this->validate([
            'symbol' => ['required', 'string', 'max:20', Rule::unique('units')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:60'],
        ], attributes: ['symbol' => 'simbol']);

        $unit = $this->editingId === null ? new Unit : Unit::query()->findOrFail($this->editingId);
        $unit->fill($data)->save();

        $this->dispatch('close-dialog', name: 'unit');
        $this->toast("Satuan {$unit->symbol} disimpan.");
    }

    public function deleteUnit(int $id): void
    {
        $this->authorize('catalog.manage');
        $unit = Unit::query()->findOrFail($id);
        $this->deleteUnused($unit, 'Satuan ini masih dipakai barang atau catatan angkutan.');

        $this->toast("Satuan {$unit->symbol} dihapus.");
    }

    public function render(): View
    {
        $this->authorize('open-catalog');

        return view('catalog.lists', [
            'canManage' => auth()->user()->can('catalog.manage'),
            'kinds' => ItemKind::cases(),
            'categories' => ItemCategory::query()->withCount('items')->orderBy('kind')->orderBy('name')->get(),
            'units' => Unit::query()->withCount('items', 'conversions')->orderBy('symbol')->get(),
        ])->title('Kategori dan satuan');
    }

    /**
     * @param  array<string, string>  $values
     */
    private function openForm(string $dialog, ?int $id = null, array $values = []): void
    {
        $this->authorize('catalog.manage');
        $this->reset('name', 'kind', 'symbol');
        $this->resetValidation();
        $this->editingId = $id;
        $this->fill($values);

        $this->dispatch('open-dialog', name: $dialog);
    }

    /**
     * The database knows every use of the record, also by modules that Core does not know.
     */
    private function deleteUnused(ItemCategory|Unit $record, string $message): void
    {
        try {
            $record->getConnection()->transaction(fn () => $record->delete());
        } catch (QueryException $exception) {
            throw_unless($exception->getCode() === '23000', $exception);

            throw new BusinessRuleViolation($message);
        }
    }
}
