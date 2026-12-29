<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\MovementType;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MovementIndex extends Component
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
        $this->authorize(EquipmentAccess::VIEW, $this->project);

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('equipment::movements.index', [
            'movements' => EquipmentMovement::query()
                ->where(fn (Builder $query) => $query->where('from_project_id', $this->project->id)->orWhere('to_project_id', $this->project->id))
                ->with('fromProject', 'toProject')
                ->withCount('items')
                ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereAny(['number', 'handed_by', 'received_by'], 'like', $search)
                    ->orWhereHas('items.unit', fn (Builder $query) => $query
                        ->whereAny(['code', 'serial_number'], 'like', $search)
                        ->orWhereHas('item', fn (Builder $query) => $query->whereLike('name', $search)))))
                ->when(MovementType::tryFrom($this->type), fn (Builder $query, MovementType $type) => $query->where('type', $type))
                ->latest('moved_on')
                ->latest('id')
                ->paginate(30),
            'types' => MovementType::cases(),
            'isFiltered' => trim($this->search).$this->type !== '',
        ])->title('Serah terima alat');
    }
}
