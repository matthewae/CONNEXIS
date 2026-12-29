<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\Queries\OrderableLines;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class OrderIndex extends Component
{
    use WithPagination;

    #[Locked]
    public Project $project;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'status')]
    public string $status = '';

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function render(OrderableLines $orderable): View
    {
        $this->authorize('procurement.orders.view', $this->project);

        $user = auth()->user();
        $canSeePrices = $user->can('internal-prices.view', $this->project);
        $canManage = $this->project->status->isOpen() && $canSeePrices && $user->can('procurement.orders.manage', $this->project);
        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('procurement::orders.index', [
            'canManage' => $canManage,
            'canSeePrices' => $canSeePrices,
            'waitingCount' => $canManage ? count($orderable->options($this->project)) : 0,
            'statuses' => PurchaseOrderStatus::cases(),
            'isFiltered' => trim($this->search).$this->status !== '',
            'orders' => PurchaseOrder::query()
                ->whereBelongsTo($this->project)
                ->with('vendor')
                ->withCount('items')
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('number', $search)
                    ->orWhereHas('vendor', fn ($query) => $query->whereLike('name', $search))
                    ->orWhereHas('items.item', fn ($query) => $query->whereLike('name', $search)->orWhereLike('code', $search))))
                ->when(
                    PurchaseOrderStatus::tryFrom($this->status),
                    fn ($query, PurchaseOrderStatus $status) => $query->where('status', $status),
                    fn ($query) => $query->where('status', '!=', PurchaseOrderStatus::Cancelled),
                )
                ->latest('id')
                ->paginate(20),
        ])->title('Pembelian');
    }
}
