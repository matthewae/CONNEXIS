<?php

namespace App\Core\Audit\Livewire;

use App\Core\Access\AccessControl;
use App\Core\Access\PermissionCatalog;
use App\Core\Audit\AuditEntry;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The history of the company, or of one project when it is opened from that project.
 */
class AuditIndex extends Component
{
    use WithPagination;

    #[Locked]
    public ?Project $project = null;

    #[Url(as: 'oleh')]
    public string $user_id = '';

    #[Url(as: 'jenis')]
    public string $type = '';

    #[Url(as: 'dari')]
    public string $from = '';

    #[Url(as: 'sampai')]
    public string $until = '';

    public function mount(?Project $project = null): void
    {
        $this->project = $project?->exists ? $project : null;
    }

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('user_id', 'type', 'from', 'until');
        $this->resetPage();
    }

    public function render(AccessControl $access, PermissionCatalog $permissions): View
    {
        $this->authorize('audit.view', $this->project);

        $user = auth()->user();
        $readable = array_values(array_filter(
            array_keys($permissions->defaultGrants()),
            fn (string $permission): bool => $access->allows($user, $permission, $this->project),
        ));

        $logs = AuditLog::query()
            ->with('user', 'project')
            ->when($this->project !== null, fn ($query) => $query->whereBelongsTo($this->project))
            ->where(fn ($query) => $query->whereNull('visible_with')->orWhereIn('visible_with', $readable))
            ->when($this->user_id !== '', fn ($query) => $query->where('user_id', $this->user_id))
            ->when($this->type !== '', fn ($query) => $query->where('subject_type', $this->type))
            ->when($this->date($this->from), fn ($query, Carbon $date) => $query->where('created_at', '>=', $date))
            ->when($this->date($this->until), fn ($query, Carbon $date) => $query->where('created_at', '<', $date->addDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(30);

        return view('audit.index', [
            'logs' => $logs,
            'entries' => array_map(fn (AuditLog $log): AuditEntry => new AuditEntry($log), $logs->items()),
            'isFiltered' => $this->user_id.$this->type.$this->from.$this->until !== '',
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'types' => __('audit.subjects'),
        ])->title('Riwayat perubahan');
    }

    private function date(string $value): ?Carbon
    {
        return Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $value) : null;
    }
}
