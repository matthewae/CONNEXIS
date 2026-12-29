<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportCatalog;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Queries\OvertimeLoad;
use App\Modules\Workforce\Queries\OvertimeOptions;
use App\Modules\Workforce\Reports\OvertimeReport;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class OvertimeIndex extends Component
{
    use WithPagination;

    #[Locked]
    public Project $project;

    public function render(WorkerAccess $access, OvertimeOptions $options, OvertimeLoad $load, ReportCatalog $reports): View
    {
        $days = $options->lookbackDays($this->project, today());

        return view('workforce::overtime.index', [
            'assignments' => OvertimeAssignment::query()
                ->whereBelongsTo($this->project)
                ->with('crew.worker', 'crew.assignment')
                ->orderByDesc('work_date')
                ->orderByDesc('id')
                ->paginate(20),
            'days' => $days,
            'turns' => $days === 0 ? collect() : $this->turns($load, $days),
            'canManage' => $this->project->status->isOpen() && $access->holds(auth()->user(), WorkerAccess::MANAGE_OVERTIME, $this->project),
            'canPrint' => isset($reports->for(auth()->user(), $this->project)[OvertimeReport::KEY]),
        ])->title('Lembur');
    }

    /**
     * How often everyone on the crew had overtime lately, those with the least first.
     *
     * @return Collection<int, array{name: string, detail: string, count: int, minutes: int}>
     */
    private function turns(OvertimeLoad $load, int $days): Collection
    {
        $crew = ProjectWorker::query()->whereBelongsTo($this->project)->during(today())->with('worker.position')->get();
        $worked = $load->worked(array_values($crew->map(fn (ProjectWorker $member): int => $member->worker_id)->all()), today()->subDays($days - 1), today());

        return $crew->toBase()
            ->map(fn (ProjectWorker $member): array => [
                'name' => $member->worker->name,
                'detail' => "{$member->worker->position->name}, {$member->worker->class->label()}",
                ...($worked[$member->worker_id] ?? ['count' => 0, 'minutes' => 0]),
            ])
            ->sortBy([['count', 'asc'], ['minutes', 'asc'], ['name', 'asc']])
            ->values();
    }
}
