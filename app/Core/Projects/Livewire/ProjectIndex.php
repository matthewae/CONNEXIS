<?php

namespace App\Core\Projects\Livewire;

use App\Core\Access\AccessControl;
use App\Core\Costing\FolderCosts;
use App\Core\Projects\Actions\DeleteProjectFolder;
use App\Core\Projects\Actions\SaveProjectFolder;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Projects\ProjectGroup;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every project that the user may open, with projects that belong together in one folder.
 */
class ProjectIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    private const PER_PAGE = 20;

    /** Projects of one folder share a number, and every other project has its own. */
    private const GROUP = 'COALESCE(project_folder_id, -id)';

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Locked]
    public ?int $folderId = null;

    public string $folderName = '';

    /** @var list<string> projects in the folder that is being edited */
    public array $folderProjects = [];

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function editFolder(?int $id = null): void
    {
        $this->authorize('projects.manage');
        $this->resetValidation();

        $folder = $id === null ? null : ProjectFolder::query()->findOrFail($id);

        $this->folderId = $folder?->id;
        $this->folderName = (string) $folder?->name;
        $this->folderProjects = $folder === null ? [] : array_map(strval(...), $folder->projects()->pluck('id')->all());
        $this->dispatch('open-dialog', name: 'folder');
    }

    public function saveFolder(SaveProjectFolder $save): void
    {
        $this->authorize('projects.manage');
        $this->folderName = trim($this->folderName);
        $this->validate([
            'folderName' => ['required', 'string', 'max:150', Rule::unique('project_folders', 'name')->ignore($this->folderId)],
            'folderProjects' => ['array'],
            'folderProjects.*' => ['integer', Rule::exists('projects', 'id')],
        ], ['folderName.unique' => 'Sudah ada folder dengan nama ini.'], ['folderName' => 'nama folder']);

        $folder = $this->folderId === null ? null : ProjectFolder::query()->findOrFail($this->folderId);
        $save->handle(auth()->user(), $folder, $this->folderName, array_map(intval(...), $this->folderProjects));

        $this->dispatch('close-dialog', name: 'folder');
        $this->toast("Folder {$this->folderName} disimpan.");
    }

    public function deleteFolder(int $id, DeleteProjectFolder $delete): void
    {
        $folder = ProjectFolder::query()->findOrFail($id);
        $delete->handle(auth()->user(), $folder);

        $this->toast("Folder {$folder->name} dihapus.");
    }

    public function render(AccessControl $access, FolderCosts $costs): View
    {
        $user = auth()->user();
        $visible = $access->visibleProjects($user);
        $status = ProjectStatus::tryFrom($this->status);
        $search = trim($this->search);
        $matching = $visible->clone()
            ->when($search !== '', fn ($query) => $query->search($search))
            ->when($status !== null, fn ($query) => $query->where('status', $status));
        $canManage = $user->can('projects.manage');
        $isFiltered = $search !== '' || $status !== null;

        return view('projects.index', [
            'hasAnyProject' => $visible->exists(),
            'isFiltered' => $isFiltered,
            'groups' => $this->groups($matching),
            'canManage' => $canManage,
            'seesCosts' => fn (ProjectGroup $group): bool => $group->projects->contains(fn (Project $project): bool => $costs->isReadable($user, $project)),
            'emptyFolders' => $canManage && ! $isFiltered ? ProjectFolder::query()->doesntHave('projects')->orderBy('name')->get() : [],
            'choices' => $canManage ? $this->choices() : [],
        ])->title('Proyek');
    }

    /**
     * Whole folders per page, with the newest project deciding the place of its folder.
     *
     * @param  Builder<Project>  $matching
     * @return LengthAwarePaginator<int, ProjectGroup>
     */
    private function groups(Builder $matching): LengthAwarePaginator
    {
        $page = $matching->clone()->toBase()
            ->selectRaw(self::GROUP.' as group_key')
            ->groupByRaw(self::GROUP)
            ->orderByRaw('MAX(starts_on) DESC')
            ->orderByRaw('MIN(id)')
            ->paginate(self::PER_PAGE);
        $keys = array_map(intval(...), array_column($page->items(), 'group_key'));

        $groups = ProjectGroup::from(
            $matching->with('client', 'folder')
                ->where(fn (Builder $query) => $query
                    ->whereIn('project_folder_id', array_filter($keys, fn (int $key): bool => $key > 0))
                    ->orWhereIn('id', array_map(abs(...), array_filter($keys, fn (int $key): bool => $key < 0))))
                ->orderBy('name')
                ->get(),
        )->sortBy(fn (ProjectGroup $group): int|false => array_search($group->folder->id ?? -$group->projects->firstOrFail()->id, $keys, true))->values();

        return new LengthAwarePaginator($groups, $page->total(), $page->perPage(), $page->currentPage(), ['path' => $page->path()]);
    }

    /**
     * Projects that may be put in the folder: its own, and those without a folder.
     *
     * @return Collection<int, Project>
     */
    private function choices(): Collection
    {
        return Project::query()
            ->where(fn (Builder $query) => $query->whereNull('project_folder_id')->when($this->folderId !== null, fn ($query) => $query->orWhere('project_folder_id', $this->folderId)))
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
    }
}
