<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\ChangeCrew;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Queries\WorkerRates;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The workers of one project.
 */
class CrewIndex extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Url(as: 'keluar')]
    public bool $with_former = false;

    /** @var list<int> */
    public array $selected = [];

    public string $joined_on = '';

    #[Locked]
    public ?int $leaving = null;

    public string $left_on = '';

    public function mount(): void
    {
        $this->joined_on = $this->left_on = today()->toDateString();
    }

    public function add(ChangeCrew $change): void
    {
        $data = $this->validate([
            'selected' => ['required', 'array', 'max:200'],
            'selected.*' => ['integer'],
            'joined_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'selected.required' => 'Pilih paling sedikit satu pekerja.',
            'joined_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['joined_on' => 'tanggal mulai bekerja']);

        $added = $change->add(auth()->user(), $this->project, array_values(array_map(intval(...), $data['selected'])), Carbon::createFromFormat('!Y-m-d', $data['joined_on']));

        $this->reload("{$added} pekerja masuk ke proyek ini.");
    }

    public function askToLeave(int $id): void
    {
        $this->leaving = $id;
        $this->left_on = today()->toDateString();
        $this->resetValidation();
        $this->dispatch('open-dialog', name: 'leave');
    }

    public function leave(ChangeCrew $change): void
    {
        $data = $this->validate(
            ['left_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
            ['left_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.', 'left_on.before_or_equal' => 'Hari terakhir tidak bisa sesudah hari ini.'],
            ['left_on' => 'hari terakhir'],
        );
        $crew = ProjectWorker::query()->whereBelongsTo($this->project)->with('worker')->findOrFail($this->leaving);

        $change->remove(auth()->user(), $crew, Carbon::createFromFormat('!Y-m-d', $data['left_on']));

        $this->reload("{$crew->worker->name} keluar dari proyek ini.");
    }

    public function render(WorkerAccess $access, WorkerRates $rates): View
    {
        $user = auth()->user();
        $canManage = $this->project->status->isOpen() && $access->holds($user, WorkerAccess::MANAGE, $this->project);
        $crew = ProjectWorker::query()
            ->whereBelongsTo($this->project)
            ->when(! $this->with_former, fn ($query) => $query->whereNull('left_on'))
            ->with('worker.position')
            ->get()
            ->sortBy(fn (ProjectWorker $crew): array => [$crew->left_on !== null, mb_strtolower($crew->worker->name)])
            ->values();

        return view('workforce::crew.index', [
            'crew' => $crew,
            'canManage' => $canManage,
            'rates' => $access->holds($user, WorkerAccess::SEE_WAGES, $this->project)
                ? $rates->on(today(), array_values($crew->pluck('worker_id')->all()), $this->project)
                : null,
            'candidates' => $canManage ? $this->candidates() : [],
            'leavingName' => $crew->firstWhere('id', $this->leaving)?->worker->name,
        ])->title('Pekerja proyek');
    }

    /**
     * Active workers who are not on this crew. People who manage a crew may look for a colleague by
     * name, but see nothing else about workers of other projects.
     *
     * @return list<array{id: int, name: string, code: string, detail: string}>
     */
    private function candidates(): array
    {
        return array_values(Worker::query()
            ->where('is_active', true)
            ->whereDoesntHave('crews', fn ($query) => $query->whereBelongsTo($this->project)->whereNull('left_on'))
            ->with('position')
            ->orderBy('name')
            ->get()
            ->map(fn (Worker $worker): array => [
                'id' => $worker->id,
                'name' => $worker->name,
                'code' => $worker->code,
                'detail' => "{$worker->position->name}, {$worker->class->label()}",
            ])
            ->all());
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('workforce.crew.index', $this->project);
    }
}
