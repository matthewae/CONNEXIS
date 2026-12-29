<?php

namespace App\Modules\Logistics\Livewire;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportType;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The short list of kinds of transport that all projects share.
 */
class TypeIndex extends Component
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
        $type = TransportType::query()->findOrFail($id);
        $this->openForm($type->id, $type->name, $type->is_active);
    }

    public function save(): void
    {
        $this->authorize(LogisticsAccess::MANAGE);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('transport_types')->ignore($this->editingId)],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'nama jenis angkutan']);

        $type = $this->editingId === null ? new TransportType : TransportType::query()->findOrFail($this->editingId);
        $type->fill($data)->save();

        $this->dispatch('close-dialog', name: 'type');
        $this->toast("Jenis angkutan {$type->name} disimpan.");
    }

    public function delete(int $id): void
    {
        $this->authorize(LogisticsAccess::MANAGE);
        $type = TransportType::query()->findOrFail($id);

        try {
            $type->getConnection()->transaction(fn () => $type->delete());
        } catch (QueryException $exception) {
            throw_unless($exception->getCode() === '23000', $exception);

            throw new BusinessRuleViolation('Jenis ini sudah dipakai order. Nonaktifkan saja supaya tidak bisa dipilih lagi.');
        }

        $this->toast("Jenis angkutan {$type->name} dihapus.");
    }

    public function render(): View
    {
        $this->authorize('anywhere', LogisticsAccess::VIEW);

        return view('logistics::types.index', [
            'canManage' => auth()->user()->can(LogisticsAccess::MANAGE),
            'types' => TransportType::query()->withCount('orders')->orderBy('name')->get(),
        ])->title('Jenis angkutan');
    }

    private function openForm(?int $id, string $name, bool $isActive): void
    {
        $this->authorize(LogisticsAccess::MANAGE);
        $this->resetValidation();
        $this->editingId = $id;
        $this->name = $name;
        $this->is_active = $isActive;

        $this->dispatch('open-dialog', name: 'type');
    }
}
