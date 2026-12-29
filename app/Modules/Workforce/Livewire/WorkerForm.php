<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Registers a worker or changes the public details. The identity, files, and wages of a registered
 * worker are changed on the page of the worker.
 */
class WorkerForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?Worker $worker = null;

    public string $name = '';

    public string $class = '';

    public string $position_id = '';

    public string $phone = '';

    public string $notes = '';

    public string $project_id = '';

    public string $starts_on = '';

    public string $identity_number = '';

    public string $address = '';

    public string $daily_rate = '';

    /** Someone with this name is registered already, and the user says that this is another person. */
    public bool $is_namesake = false;

    #[Locked]
    public string $namesake = '';

    public function mount(WorkerAccess $access, ?Worker $worker = null): void
    {
        if ($worker?->exists) {
            $access->ensure(auth()->user(), WorkerAccess::MANAGE, $worker);
            $this->worker = $worker;
            $this->fill([
                'name' => $worker->name,
                'class' => $worker->class->value,
                'position_id' => (string) $worker->position_id,
                'phone' => (string) $worker->phone,
                'notes' => (string) $worker->notes,
            ]);

            return;
        }

        $projects = $this->projects($access);
        abort_unless($projects->isNotEmpty() || $access->holds(auth()->user(), WorkerAccess::MANAGE), 403);

        $this->starts_on = today()->toDateString();
        $chosen = $projects->firstWhere('code', request()->query('proyek')) ?? ($projects->count() === 1 ? $projects->first() : null);
        $this->project_id = (string) $chosen?->id;
    }

    public function save(SaveWorker $save, WorkerAccess $access, bool $another = false): void
    {
        $this->identity_number = preg_replace('/[\s.\-]/', '', $this->identity_number) ?? '';
        $data = $this->validate($this->rules($access), [
            'project_id.required' => 'Pilih proyek tempat pekerja ini bekerja.',
            'identity_number.digits' => 'NIK terdiri dari 16 angka.',
            'starts_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], [
            'name' => 'nama', 'class' => 'golongan', 'position_id' => 'jabatan', 'phone' => 'nomor telepon', 'notes' => 'catatan',
            'project_id' => 'proyek', 'starts_on' => 'tanggal mulai bekerja', 'identity_number' => 'NIK', 'address' => 'alamat', 'daily_rate' => 'tarif harian',
        ]);

        if ($this->isUnexpectedNamesake($data['name'])) {
            return;
        }

        $details = [
            'name' => trim($data['name']),
            'class' => $data['class'],
            'position_id' => (int) $data['position_id'],
            'phone' => $data['phone'] === '' ? null : $data['phone'],
            'notes' => $data['notes'] === '' ? null : $data['notes'],
        ];

        if ($this->worker !== null) {
            $worker = $save->update(auth()->user(), $this->worker, $details);
        } else {
            $worker = $save->register(
                auth()->user(),
                $details,
                $data['project_id'] === '' ? null : Project::query()->findOrFail($data['project_id']),
                Carbon::createFromFormat('!Y-m-d', $data['starts_on']),
                $data['identity_number'] === '' ? null : $data['identity_number'],
                $data['address'] === '' ? null : $data['address'],
                ($data['daily_rate'] ?? '') === '' ? null : IndonesianNumber::parse($data['daily_rate']),
            );
        }

        if ($another) {
            $this->reset('name', 'phone', 'notes', 'identity_number', 'address', 'is_namesake', 'namesake');
            $this->toast("{$worker->name} terdaftar dengan nomor {$worker->code}.");
            $this->js("document.getElementById('name').focus()");

            return;
        }

        session()->flash('toast', $this->worker !== null ? "{$worker->name} disimpan." : "{$worker->name} terdaftar dengan nomor {$worker->code}.");
        $this->redirectRoute('workforce.workers.show', $worker);
    }

    public function render(WorkerAccess $access): View
    {
        return view('workforce::workers.form', [
            'classes' => WorkerClass::cases(),
            'positions' => Position::query()->where('is_active', true)->when($this->worker, fn ($query) => $query->orWhere('id', $this->worker->position_id))->orderBy('name')->get(['id', 'name']),
            'projects' => $this->worker === null ? $this->projects($access) : [],
            'needsProject' => ! $access->holds(auth()->user(), WorkerAccess::MANAGE),
            'canSetWage' => $access->holds(auth()->user(), WorkerAccess::SET_WAGES),
        ])->title($this->worker === null ? 'Daftarkan pekerja' : "Ubah {$this->worker->name}");
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(WorkerAccess $access): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'class' => ['required', Rule::enum(WorkerClass::class)],
            'position_id' => ['required', Rule::exists('positions', 'id')],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($this->worker !== null) {
            return $rules;
        }

        $user = auth()->user();

        return [
            ...$rules,
            'project_id' => [$access->holds($user, WorkerAccess::MANAGE) ? 'nullable' : 'required', Rule::in($this->projects($access)->modelKeys())],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'identity_number' => ['nullable', 'digits:16'],
            'address' => ['nullable', 'string', 'max:300'],
            ...$access->holds($user, WorkerAccess::SET_WAGES) ? ['daily_rate' => ['nullable', new IndonesianDecimal(max: '100000000', exclusiveMin: true)]] : [],
        ];
    }

    /**
     * Registering one person twice pays them twice, so the same name is asked about once.
     */
    private function isUnexpectedNamesake(string $name): bool
    {
        if ($this->is_namesake) {
            return false;
        }

        $other = Worker::query()
            ->whereLike('name', addcslashes(trim($name), '%_\\'))
            ->when($this->worker, fn ($query) => $query->whereKeyNot($this->worker->id))
            ->with('position')
            ->first();
        $this->namesake = $other === null ? '' : "{$other->auditLabel()}, {$other->position->name}";

        return $other !== null;
    }

    /**
     * @return Collection<int, Project>
     */
    private function projects(WorkerAccess $access): Collection
    {
        return $access->projects(auth()->user(), WorkerAccess::MANAGE)->open()->orderBy('name')->get(['id', 'code', 'name']);
    }
}
