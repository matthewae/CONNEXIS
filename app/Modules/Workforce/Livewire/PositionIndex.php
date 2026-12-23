<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The short list of positions that all projects share.
 */
class PositionIndex extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public bool $is_active = true;

    public function create(): void
    {
        $this->openForm(null, '', true);
    }

    public function edit(int $id): void
    {
        $position = Position::query()->findOrFail($id);
        $this->openForm($position->id, $position->name, $position->is_active);
    }

    public function save(): void
    {
        $this->authorize(WorkerAccess::MANAGE);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('positions')->ignore($this->editingId)],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'nama jabatan']);

        $position = $this->editingId === null ? new Position : Position::query()->findOrFail($this->editingId);
        $position->fill($data)->save();

        $this->dispatch('close-dialog', name: 'position');
        $this->toast("Jabatan {$position->name} disimpan.");
    }

    public function delete(int $id): void
    {
        $this->authorize(WorkerAccess::MANAGE);
        $position = Position::query()->findOrFail($id);

        try {
            $position->getConnection()->transaction(fn () => $position->delete());
        } catch (QueryException $exception) {
            throw_unless($exception->getCode() === '23000', $exception);

            throw new BusinessRuleViolation('Jabatan ini masih dipakai. Nonaktifkan saja supaya tidak bisa dipilih lagi.');
        }

        $this->toast("Jabatan {$position->name} dihapus.");
    }

    public function render(): View
    {
        $this->authorize('anywhere', WorkerAccess::VIEW);

        return view('workforce::workers.positions', [
            'canManage' => auth()->user()->can(WorkerAccess::MANAGE),
            'positions' => Position::query()->withCount('workers')->orderBy('name')->get(),
        ])->title('Jabatan');
    }

    private function openForm(?int $id, string $name, bool $isActive): void
    {
        $this->authorize(WorkerAccess::MANAGE);
        $this->resetValidation();
        $this->editingId = $id;
        $this->name = $name;
        $this->is_active = $isActive;

        $this->dispatch('open-dialog', name: 'position');
    }
}
