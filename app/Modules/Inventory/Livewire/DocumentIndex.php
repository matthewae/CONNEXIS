<?php

namespace App\Modules\Inventory\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class DocumentIndex extends Component
{
    use WithPagination;

    #[Locked]
    public Project $project;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'jenis')]
    public string $type = '';

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'type');
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize('inventory.view', $this->project);

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('inventory::documents.index', [
            'canManage' => auth()->user()->can('inventory.manage', $this->project),
            'types' => StockDocumentType::cases(),
            'isFiltered' => trim($this->search).$this->type !== '',
            'documents' => StockDocument::query()
                ->whereBelongsTo($this->project)
                ->with('warehouse', 'destination')
                ->withCount('items')
                ->when(StockDocumentType::tryFrom($this->type), fn ($query, StockDocumentType $type) => $query->where('type', $type))
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('number', $search)
                    ->orWhereLike('work_area', $search)
                    ->orWhereHas('items.item', fn ($query) => $query->whereLike('name', $search)->orWhereLike('code', $search))))
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [StockDocumentStatus::Pending->value])
                ->latest('occurred_on')
                ->latest('id')
                ->paginate(20),
        ])->title('Transaksi stok');
    }
}
