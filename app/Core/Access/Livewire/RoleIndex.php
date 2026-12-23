<?php

namespace App\Core\Access\Livewire;

use App\Core\Access\Models\Role;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class RoleIndex extends Component
{
    public function render(): View
    {
        return view('access.roles', [
            'canManage' => auth()->user()->isSuperAdministrator(),
            'roles' => Role::query()->withCount('users', 'projectMembers')->orderBy('id')->get(),
        ])->title('Peran dan izin');
    }
}
