<?php

namespace App\Core\Documents\Livewire;

use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentStatus;
use App\Core\Projects\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class DocumentIndex extends Component
{
    use WithPagination;

    #[Locked]
    public Project $project;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'kategori')]
    public string $category = '';

    #[Url(as: 'status')]
    public string $status = '';

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'category', 'status');
        $this->resetPage();
    }

    public function render(DocumentAccess $access): View
    {
        $this->authorize('documents.view', $this->project);

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('documents.index', [
            'canManage' => auth()->user()->can('documents.manage', $this->project),
            'categories' => DocumentCategory::cases(),
            'statuses' => DocumentStatus::cases(),
            'isFiltered' => trim($this->search).$this->category.$this->status !== '',
            'documents' => $access->visible(auth()->user(), $this->project)
                ->with('author', 'latestVersion')
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('title', $search)->orWhereLike('number', $search)->orWhereLike('reference_number', $search)))
                ->when(DocumentCategory::tryFrom($this->category), fn ($query, DocumentCategory $category) => $query->where('category', $category))
                ->when(
                    DocumentStatus::tryFrom($this->status),
                    fn ($query, DocumentStatus $status) => $query->where('status', $status),
                    fn ($query) => $query->whereNotIn('status', [DocumentStatus::Voided, DocumentStatus::Attached]),
                )
                ->latest('id')
                ->paginate(20),
        ])->title('Dokumen');
    }
}
