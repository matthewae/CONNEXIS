<?php

namespace App\Core\Catalog\Livewire;

use App\Core\Catalog\ItemKind;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ItemIndex extends Component
{
    use WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'jenis')]
    public string $kind = '';

    #[Url(as: 'kategori')]
    public string $category = '';

    #[Url(as: 'nonaktif')]
    public bool $with_inactive = false;

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'kind', 'category', 'with_inactive');
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize('open-catalog');

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('catalog.items', [
            'canManage' => auth()->user()->can('catalog.manage'),
            'kinds' => ItemKind::cases(),
            'categories' => ItemCategory::query()->orderBy('name')->get(),
            'isFiltered' => trim($this->search).$this->kind.$this->category !== '',
            'items' => Item::query()
                ->with('category', 'unit')
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('name', $search)->orWhereLike('code', $search)->orWhereLike('specification', $search)))
                ->when(ItemKind::tryFrom($this->kind), fn ($query, ItemKind $kind) => $query->whereRelation('category', 'kind', $kind))
                ->when($this->category !== '', fn ($query) => $query->where('item_category_id', $this->category))
                ->when(! $this->with_inactive, fn ($query) => $query->where('is_active', true))
                ->orderBy('name')
                ->paginate(30),
        ])->title('Katalog barang');
    }
}
