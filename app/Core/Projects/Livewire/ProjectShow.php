<?php

namespace App\Core\Projects\Livewire;

use App\Core\Access\Models\Role;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Projects\Actions\AssignProjectMember;
use App\Core\Projects\Actions\RemoveProjectMember;
use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ProjectShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    public string $user_id = '';

    public string $role_id = '';

    public function assign(AssignProjectMember $assign): void
    {
        $this->authorize('projects.manage', $this->project);

        $this->validate([
            'user_id' => ['required', Rule::exists('users', 'id')],
            'role_id' => ['required', Rule::exists('roles', 'id')],
        ], attributes: ['user_id' => 'karyawan', 'role_id' => 'peran']);

        $member = $assign->handle(auth()->user(), $this->project, User::query()->findOrFail($this->user_id), Role::query()->findOrFail($this->role_id));

        $this->reset('user_id', 'role_id');
        $this->toast("{$member->user->name} ditugaskan sebagai {$member->role->label}.");
    }

    public function remove(int $memberId, RemoveProjectMember $remove): void
    {
        $member = $this->project->members()->with('user', 'role')->find($memberId);

        if ($member === null) {
            return;
        }

        $remove->handle(auth()->user(), $member);

        $this->toast("{$member->user->name} tidak lagi menjadi {$member->role->label}.");
    }

    public function toggleModule(string $key, bool $active, ModuleActivation $modules, ModuleRegistry $registry): void
    {
        $this->authorize('projects.manage', $this->project);
        abort_unless($registry->has($key), 404);

        $modules->setForProject($this->project, $key, $active);

        $this->toast('Modul '.$registry->get($key)->name().($active ? ' diaktifkan.' : ' dimatikan. Datanya tetap tersimpan.'));
    }

    public function render(ModuleActivation $modules, ModuleRegistry $registry): View
    {
        $canManage = auth()->user()->can('projects.manage', $this->project);

        $this->project->loadMissing('client', 'folder');

        return view('projects.show', [
            'canManage' => $canManage,
            'canManageCompany' => auth()->user()->can('projects.manage'),
            'members' => $this->project->members()
                ->with('user', 'role')
                ->join('users', 'users.id', '=', 'project_members.user_id')
                ->orderBy('users.name')
                ->select('project_members.*')
                ->get(),
            'businessModules' => $registry->business(),
            'activeModules' => $modules->activeModules($this->project),
            'modules' => $modules,
            'users' => $canManage ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']) : [],
            'roles' => $canManage ? Role::query()->assignableToProjects()->orderBy('label')->get(['id', 'label']) : [],
        ])->title($this->project->name);
    }
}
