<?php

namespace App\Core\Navigation;

use App\Core\Access\AccessControl;
use App\Core\Approval\ApprovalAuthority;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\CurrentProject;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectGroup;
use App\Core\Reporting\ReportCatalog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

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
        private readonly ApprovalAuthority $approvals,
        private readonly ReportCatalog $reports,
        private readonly Request $request,
    ) {}

    public function currentProject(User $user): ?Project
    {
        return $this->currentProject->orLastVisited($user);
    }

    /**
     * @return Collection<int, ProjectGroup> by name
     */
    public function switcherProjects(User $user): Collection
    {
        $projects = $this->access->visibleProjects($user)->open()->with('folder')->orderBy('name')->limit(self::SWITCHER_LIMIT)->get();

        return ProjectGroup::from($projects)
            ->sortBy(fn (ProjectGroup $group): string => Str::lower($group->folder->name ?? $group->projects->firstOrFail()->name))
            ->values();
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
                    $links[] = $this->link($item->label, $item->icon, $item->route, [$item->route, ...$item->currentWhen], $project);
                }
            }
        }

        if ($this->reports->for($user, $project) !== []) {
            $links[] = $this->link('Laporan', 'print', 'projects.reports.index', ['projects.reports.*'], $project);
        }

        if ($this->access->allows($user, 'documents.view', $project)) {
            $links[] = $this->link('Dokumen', 'file', 'projects.documents.index', ['projects.documents.*'], $project);
        }

        $tabs = $this->settingsTabs($user, $project);

        if ($tabs !== []) {
            $links[] = new NavLink('Pengaturan proyek', $tabs[0]->url, 'sliders', $this->isAnyCurrent($tabs));
        }

        if ($this->access->allows($user, 'audit.view', $project)) {
            $links[] = $this->link('Riwayat proyek', 'history', 'projects.audit', ['projects.audit'], $project);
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
            $this->link('Semua proyek', 'cube', 'projects.index', ['projects.index', 'projects.create', 'folders.*']),
            $this->link('Persetujuan', 'stamp', 'approvals.index', ['approvals.index'], waiting: $this->approvals->waitingFor($user)->count()),
            $this->link('Notifikasi', 'bell', 'notifications.index', ['notifications.index'], unread: $user->unreadNotifications()->count()),
        ];

        if ($this->access->allowsAnywhere($user, 'catalog.view')) {
            $links[] = $this->link('Katalog barang', 'boxes', 'catalog.index', ['catalog.*'], section: 'Data induk');
            $links[] = $this->link('Vendor', 'store', 'vendors.index', ['vendors.*'], section: 'Data induk');
        }

        foreach ($this->modules->enabledModules() as $module) {
            foreach ($module->companyNavigation() as $item) {
                if ($this->access->allowsAnywhere($user, $item->permission)) {
                    $links[] = $this->link($item->label, $item->icon, $item->route, [$item->route, ...$item->currentWhen], section: 'Data induk');
                }
            }
        }

        $restricted = [
            ['clients.view', 'Pemberi kerja', 'building', 'clients.index', ['clients.*'], 'Data induk'],
            ['users.view', 'Pengguna', 'people', 'users.index', ['users.*'], 'Administrasi'],
            ['roles.view', 'Peran dan izin', 'key', 'roles.index', ['roles.*'], 'Administrasi'],
        ];

        foreach ($restricted as [$permission, $label, $icon, $route, $currentWhen, $section]) {
            if ($this->access->allows($user, $permission)) {
                $links[] = $this->link($label, $icon, $route, $currentWhen, section: $section);
            }
        }

        $tabs = $this->settingsTabs($user);

        if ($tabs !== []) {
            $links[] = new NavLink('Pengaturan', $tabs[0]->url, 'sliders', $this->isAnyCurrent($tabs), 'Administrasi');
        }

        if ($this->access->allows($user, 'audit.view')) {
            $links[] = $this->link('Riwayat perubahan', 'history', 'audit.index', ['audit.index'], section: 'Administrasi');
        }

        return $links;
    }

    /**
     * Pages behind the settings menu that the user may open, for the company or for one project.
     *
     * @return list<NavLink>
     */
    public function settingsTabs(User $user, ?Project $project = null): array
    {
        $pages = $project === null
            ? [
                ['settings.manage', 'Umum', 'settings.index'],
                ['settings.manage', 'Persetujuan', 'approvals.flows'],
                ['modules.manage', 'Modul', 'modules.index'],
                ['client-prices.view', 'Margin', 'margins.index'],
                ['system.manage', 'Server', 'system.index'],
            ]
            : [
                ['projects.manage', 'Umum', 'projects.settings'],
                ['client-prices.view', 'Margin', 'projects.margins'],
            ];
        $tabs = [];

        foreach ($pages as [$permission, $label, $route]) {
            if ($this->access->allows($user, $permission, $project)) {
                $tabs[] = $this->link($label, 'sliders', $route, [$route], $project);
            }
        }

        return $tabs;
    }

    /**
     * @param  list<NavLink>  $links
     */
    private function isAnyCurrent(array $links): bool
    {
        return array_any($links, fn (NavLink $link): bool => $link->isCurrent);
    }

    /**
     * @param  list<string>  $currentWhen
     */
    private function link(string $label, string $icon, string $route, array $currentWhen, ?Project $project = null, ?string $section = null, int $waiting = 0, int $unread = 0): NavLink
    {
        return new NavLink(
            $label,
            route($route, $project === null ? [] : ['project' => $project]),
            $icon,
            $this->request->routeIs(...$currentWhen),
            $section,
            $waiting,
            $unread,
        );
    }
}
