<?php

namespace App\Modules\Workforce\Livewire;

use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Queries\WorkerRates;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class WorkerIndex extends Component
{
    use WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'golongan')]
    public string $class = '';

    #[Url(as: 'jabatan')]
    public string $position = '';

    #[Url(as: 'proyek')]
    public string $project = '';

    #[Url(as: 'nonaktif')]
    public bool $with_inactive = false;

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'class', 'position', 'project', 'with_inactive');
        $this->resetPage();
    }

    public function render(WorkerAccess $access, WorkerRates $rates): View
    {
        $this->authorize('anywhere', WorkerAccess::VIEW);

        $user = auth()->user();
        $projects = $access->projects($user, WorkerAccess::VIEW)->open()->orderBy('name')->get(['id', 'name']);
        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $workers = $access->visible($user)
            ->with(['position', 'crews' => fn ($query) => $query->whereNull('left_on')->whereIn('project_id', $projects->modelKeys())->with('project')])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', $search)->orWhereLike('code', $search)->orWhereLike('phone', $search)))
            ->when(WorkerClass::tryFrom($this->class), fn (Builder $query, WorkerClass $class) => $query->where('class', $class))
            ->when($this->position !== '', fn (Builder $query) => $query->where('position_id', $this->position))
            ->when($this->project !== '', fn (Builder $query) => $query->whereHas('crews', fn (Builder $query) => $query->whereNull('left_on')->where('project_id', $this->project)->whereIn('project_id', $projects->modelKeys())))
            ->when(! $this->with_inactive, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(30);

        return view('workforce::workers.index', [
            'workers' => $workers,
            'rates' => $this->visibleRates($workers, $access, $rates),
            'seesAllWages' => $access->holds($user, WorkerAccess::SEE_WAGES),
            'canManage' => $access->projects($user, WorkerAccess::MANAGE)->open()->exists() || $access->holds($user, WorkerAccess::MANAGE),
            'classes' => WorkerClass::cases(),
            'positions' => Position::query()->orderBy('name')->get(['id', 'name']),
            'projects' => $projects,
            'isFiltered' => trim($this->search).$this->class.$this->position.$this->project !== '',
        ])->title('Pekerja');
    }

    /**
     * Null when the user may not see the wage of anyone on this page.
     *
     * @param  LengthAwarePaginator<int, Worker>  $workers
     * @return ?array<int, string> general daily rate by worker
     */
    private function visibleRates(LengthAwarePaginator $workers, WorkerAccess $access, WorkerRates $rates): ?array
    {
        $user = auth()->user();
        $ids = $workers->getCollection()->modelKeys();

        if (! $access->holds($user, WorkerAccess::SEE_WAGES)) {
            $ids = Worker::query()
                ->whereKey($ids)
                ->whereHas('crews', fn (Builder $query) => $query->whereIn('project_id', $access->projects($user, WorkerAccess::SEE_WAGES)->select('id')))
                ->pluck('id')
                ->all();
        }

        return $ids === [] ? null : $rates->on(today(), array_values($ids)) + array_fill_keys($ids, '');
    }
}
