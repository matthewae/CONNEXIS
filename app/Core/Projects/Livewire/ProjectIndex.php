<?php

namespace App\Core\Projects\Livewire;

use App\Core\Access\AccessControl;
use App\Core\Projects\ProjectStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ProjectIndex extends Component
{
    use WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function render(AccessControl $access): View
    {
        $visible = $access->visibleProjects(auth()->user());
        $status = ProjectStatus::tryFrom($this->status);

        return view('projects.index', [
            'hasAnyProject' => $visible->clone()->exists(),
            'projects' => $visible
                ->with('client')
                ->when(trim($this->search) !== '', fn ($query) => $query->search(trim($this->search)))
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->orderByDesc('starts_on')
                ->orderBy('id')
                ->paginate(20),
        ])->title('Proyek');
    }
}
