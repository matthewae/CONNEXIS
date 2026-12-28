<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\RentalStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class RentalIndex extends Component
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
        $this->authorize(EquipmentAccess::VIEW_RENTALS, $this->project);

        $user = auth()->user();
        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $canSeePrices = $user->can(EquipmentAccess::SEE_PRICES, $this->project);

        return view('equipment::rentals.index', [
            'rentals' => EquipmentRental::query()
                ->whereBelongsTo($this->project)
                ->with('vendor', 'items.item')
                ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereLike('number', $search)
                    ->orWhereHas('vendor', fn (Builder $query) => $query->whereLike('name', $search))
                    ->orWhereHas('items.item', fn (Builder $query) => $query->whereLike('name', $search))))
                ->when(
                    RentalStatus::tryFrom($this->status),
                    fn (Builder $query, RentalStatus $status) => $query->where('status', $status),
                    fn (Builder $query) => $query->where('status', '!=', RentalStatus::Cancelled),
                )
                ->latest('id')
                ->paginate(20),
            'statuses' => RentalStatus::cases(),
            'isFiltered' => trim($this->search).$this->status !== '',
            'canSeePrices' => $canSeePrices,
            'canCreate' => $canSeePrices && $this->project->status->isOpen() && $user->can(EquipmentAccess::MANAGE_RENTALS, $this->project),
        ])->title('Sewa alat');
    }
}
