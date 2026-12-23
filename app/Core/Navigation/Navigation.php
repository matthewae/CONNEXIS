<?php

namespace App\Core\Navigation;

use App\Core\Access\AccessControl;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\CurrentProject;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Builds the menu from the active modules and the permissions of the user.
 */
final class Navigation
{
    private const SWITCHER_LIMIT = 50;

    public function __construct(
        private readonly AccessControl $access,
        private readonly ModuleActivation $modules,
        private readonly CurrentProject $currentProject,
        private readonly Request $request,
    ) {}

    public function currentProject(User $user): ?Project
    {
        return $this->currentProject->orLastVisited($user);
    }

    /**
     * @return Collection<int, Project>
     */
    public function switcherProjects(User $user): Collection
    {
        return $this->access->visibleProjects($user)->open()->orderBy('name')->limit(self::SWITCHER_LIMIT)->get();
    }

    /**
     * @return list<NavLink>
     */
    public function projectLinks(User $user, Project $project): array
    {
        $links = [$this->link('Ringkasan proyek', 'crane', 'projects.show', ['projects.show', 'projects.edit'], $project)];

        foreach ($this->modules->activeModules($project) as $module) {
            foreach ($module->navigation() as $item) {
                if ($this->access->allows($user, $item->permission, $project)) {
                    $links[] = $this->link($item->label, $item->icon, $item->route, [$item->route], $project);
                }
            }
        }

        return $links;
    }

    /**
     * @return list<NavLink>
     */
    public function companyLinks(User $user): array
    {
        $links = [
            $this->link('Beranda', 'home', 'home', ['home']),
            $this->link('Semua proyek', 'cube', 'projects.index', ['projects.index', 'projects.create']),
        ];

        $restricted = [
            ['clients.view', 'Pemberi kerja', 'building', 'clients.index', ['clients.*']],
            ['users.view', 'Pengguna', 'people', 'users.index', ['users.*']],
            ['roles.view', 'Peran dan izin', 'key', 'roles.index', ['roles.*']],
            ['modules.manage', 'Modul', 'sliders', 'modules.index', ['modules.*']],
        ];

        foreach ($restricted as [$permission, $label, $icon, $route, $currentWhen]) {
            if ($this->access->allows($user, $permission)) {
                $links[] = $this->link($label, $icon, $route, $currentWhen);
            }
        }

        return $links;
    }

    /**
     * @param  list<string>  $currentWhen
     */
    private function link(string $label, string $icon, string $route, array $currentWhen, ?Project $project = null): NavLink
    {
        return new NavLink(
            $label,
            route($route, $project === null ? [] : ['project' => $project]),
            $icon,
            $this->request->routeIs(...$currentWhen),
        );
    }
}
