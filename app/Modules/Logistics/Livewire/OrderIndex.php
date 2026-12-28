<?php

namespace App\Modules\Logistics\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\TransportStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class OrderIndex extends Component
{
    use WithPagination;

    /** Not a status of the order itself: it is completed, but the carrier still has to be paid. */
    private const UNPAID = 'belum-lunas';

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
        $this->authorize(LogisticsAccess::VIEW, $this->project);

        $user = auth()->user();
        $canSeeRates = $user->can(LogisticsAccess::SEE_RATES, $this->project);
        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('logistics::orders.index', [
            'orders' => TransportOrder::query()
                ->whereBelongsTo($this->project)
                ->with('type', 'vendor', 'lines.unit')
                ->when($canSeeRates, fn (Builder $query) => $query->withPaid())
                ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereLike('number', $search)
                    ->orWhereLike('origin', $search)
                    ->orWhereLike('destination', $search)
                    ->orWhereLike('vehicle_number', $search)
                    ->orWhereLike('purchase_order_reference', $search)
                    ->orWhereHas('vendor', fn (Builder $query) => $query->whereLike('name', $search))
                    ->orWhereHas('lines', fn (Builder $query) => $query->whereLike('description', $search))))
                ->when($canSeeRates && $this->status === self::UNPAID, fn (Builder $query) => $query->unpaidOnly())
                ->when(
                    TransportStatus::tryFrom($this->status),
                    fn (Builder $query, TransportStatus $status) => $query->where('status', $status),
                    fn (Builder $query) => $query->where('status', '!=', TransportStatus::Cancelled),
                )
                ->latest('transported_on')
                ->latest('id')
                ->paginate(20),
            'statuses' => [
                ...array_column(array_map(fn (TransportStatus $status): array => [$status->value, $status->label()], TransportStatus::cases()), 1, 0),
                ...$canSeeRates ? [self::UNPAID => 'Selesai, belum lunas'] : [],
            ],
            'isFiltered' => trim($this->search).$this->status !== '',
            'canSeeRates' => $canSeeRates,
            'canCreate' => $this->project->status->isOpen() && $user->can(LogisticsAccess::MANAGE, $this->project),
            'canManageTypes' => $user->can(LogisticsAccess::MANAGE),
        ])->title('Angkutan');
    }
}
