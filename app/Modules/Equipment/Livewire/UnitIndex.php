<?php

namespace App\Modules\Equipment\Livewire;

use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * All equipment that is followed one by one, wherever it is.
 */
class UnitIndex extends Component
{
    use WithPagination;

    /** Value of the place filter for the store of the company, which is not a project. */
    public const STORE = 'gudang';

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'lokasi')]
    public string $place = '';

    #[Url(as: 'status')]
    public string $status = '';

    #[Url(as: 'milik')]
    public string $ownership = '';

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'place', 'status', 'ownership');
        $this->resetPage();
    }

    public function render(EquipmentAccess $access): View
    {
        $this->authorize('anywhere', EquipmentAccess::VIEW);

        $user = auth()->user();
        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $status = UnitStatus::tryFrom($this->status);

        return view('equipment::units.index', [
            'units' => $access->visible($user)
                ->with('item', 'project')
                ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereAny(['code', 'serial_number', 'description', 'holder_name'], 'like', $search)
                    ->orWhereHas('item', fn (Builder $query) => $query->whereAny(['name', 'code'], 'like', $search))))
                ->when($this->place === self::STORE, fn (Builder $query) => $query->whereNull('project_id'))
                ->when(ctype_digit($this->place), fn (Builder $query) => $query->where('project_id', $this->place))
                ->when($status, fn (Builder $query) => $query->where('status', $status), fn (Builder $query) => $query->whereIn('status', UnitStatus::active()))
                ->when(Ownership::tryFrom($this->ownership), fn (Builder $query, Ownership $ownership) => $query->where('ownership', $ownership))
                ->orderBy('code')
                ->paginate(30),
            'projects' => $access->projects($user, EquipmentAccess::VIEW)->orderBy('name')->get(['id', 'name']),
            'statuses' => UnitStatus::cases(),
            'ownerships' => Ownership::cases(),
            'isFiltered' => trim($this->search).$this->place.$this->status.$this->ownership !== '',
            'canRegister' => $access->holds($user, EquipmentAccess::MANAGE, null) || $access->projects($user, EquipmentAccess::MANAGE)->open()->exists(),
            'canMoveFromStore' => $access->holds($user, EquipmentAccess::MANAGE, null),
            'canSeeRates' => $user->can('anywhere', EquipmentAccess::SEE_PRICES),
        ])->title('Daftar alat');
    }
}
