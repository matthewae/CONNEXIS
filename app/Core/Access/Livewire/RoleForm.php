<?php

namespace App\Core\Access\Livewire;

use App\Core\Access\Ability;
use App\Core\Access\Actions\DeleteRole;
use App\Core\Access\Actions\SaveRole;
use App\Core\Access\Models\Role;
use App\Core\Access\PermissionCatalog;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class RoleForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?Role $role = null;

    public string $label = '';

    public string $description = '';

    /** @var list<string> */
    public array $permissions = [];

    public function mount(?Role $role = null): void
    {
        if (! $role?->exists) {
            abort_unless(auth()->user()->isSuperAdministrator(), 403);

            return;
        }

        $this->role = $role;
        $this->label = $role->label;
        $this->description = (string) $role->description;
        $this->permissions = $role->permissions->pluck('name')->all();
    }

    public function save(SaveRole $save): void
    {
        $data = $this->validate([
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);

        $save->handle(auth()->user(), $this->role, [
            'label' => $data['label'],
            'description' => $data['description'] === '' ? null : $data['description'],
        ], $data['permissions']);

        session()->flash('toast', "Peran {$data['label']} disimpan.");
        $this->redirectRoute('roles.index');
    }

    public function delete(DeleteRole $delete): void
    {
        $delete->handle(auth()->user(), $this->role);

        session()->flash('toast', "Peran {$this->role->label} dihapus.");
        $this->redirectRoute('roles.index');
    }

    public function render(PermissionCatalog $catalog): View
    {
        return view('access.role-form', [
            'canManage' => auth()->user()->isSuperAdministrator() && ! $this->role?->isSuperAdministrator(),
            'groups' => $catalog->groups(),
            'abilities' => Ability::cases(),
        ])->title($this->role === null ? 'Buat peran' : $this->role->label);
    }
}
