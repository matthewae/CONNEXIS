<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class RequisitionIndex extends Component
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

    public function render(): View
    {
        $this->authorize('procurement.requests.view', $this->project);

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('procurement::requisitions.index', [
            'canManage' => $this->project->status->isOpen() && auth()->user()->can('procurement.requests.manage', $this->project),
            'statuses' => RequisitionStatus::cases(),
            'isFiltered' => trim($this->search).$this->status !== '',
            'requisitions' => Requisition::query()
                ->whereBelongsTo($this->project)
                ->with('requester', 'items.item')
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('number', $search)
                    ->orWhereLike('purpose', $search)
                    ->orWhereHas('items.item', fn ($query) => $query->whereLike('name', $search)->orWhereLike('code', $search))))
                ->when(
                    RequisitionStatus::tryFrom($this->status),
                    fn ($query, RequisitionStatus $status) => $query->where('status', $status),
                    fn ($query) => $query->where('status', '!=', RequisitionStatus::Cancelled),
                )
                ->latest('id')
                ->paginate(20),
        ])->title('Permintaan barang');
    }
}
