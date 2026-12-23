<?php

namespace App\Core\Projects\Livewire;

use App\Core\Projects\Actions\CreateProject;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ProjectForm extends Component
{
    #[Locked]
    public ?Project $project = null;

    public string $code = '';

    public string $name = '';

    public string $client_id = '';

    public string $contract_context = '';

    public string $contract_number = '';

    public string $location = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $status = 'planned';

    public function mount(?Project $project = null): void
    {
        if ($project?->exists) {
            $this->authorize('projects.manage', $project);
            $this->project = $project;
            $this->fill([
                'code' => $project->code,
                'name' => $project->name,
                'client_id' => (string) $project->client_id,
                'contract_context' => $project->contract_context->value,
                'contract_number' => (string) $project->contract_number,
                'location' => (string) $project->location,
                'starts_on' => $project->starts_on->toDateString(),
                'ends_on' => (string) $project->ends_on?->toDateString(),
                'status' => $project->status->value,
            ]);

            return;
        }

        $this->authorize('projects.manage');
    }

    public function save(CreateProject $create): void
    {
        $this->authorize('projects.manage', $this->project);

        $this->code = Str::upper(trim($this->code));

        $data = array_map(fn (string $value): ?string => $value === '' ? null : $value, $this->validate());

        if ($this->project === null) {
            $project = $create->handle(auth()->user(), $data);
            session()->flash('toast', 'Proyek dibuat. Sekarang tugaskan karyawannya.');
        } else {
            $project = $this->project;
            $project->update($data);
            session()->flash('toast', 'Perubahan proyek disimpan.');
        }

        $this->redirectRoute('projects.show', $project);
    }

    public function render(): View
    {
        return view('projects.form', [
            'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
            'contexts' => ContractContext::cases(),
            'statuses' => ProjectStatus::cases(),
        ])->title($this->project === null ? 'Buat proyek' : 'Ubah proyek');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)*$/', 'not_in:BARU', Rule::unique('projects')->ignore($this->project)],
            'name' => ['required', 'string', 'max:150'],
            'client_id' => ['required', Rule::exists('clients', 'id')],
            'contract_context' => ['required', Rule::enum(ContractContext::class)],
            'contract_number' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'code.regex' => 'Kode hanya boleh berisi huruf, angka, dan tanda hubung di antaranya. Contoh: RUKO-2027.',
            'code.not_in' => 'Kode ini dipakai oleh sistem. Pilih kode lain.',
            'starts_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
            'ends_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 30/06/2027.',
        ];
    }
}
