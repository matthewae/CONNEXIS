<?php

namespace App\Core\Access\Livewire;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class UserIndex extends Component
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

    public function render(): View
    {
        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('access.users', [
            'canManage' => auth()->user()->can('users.manage'),
            'users' => User::query()
                ->with('roles')
                ->with('projectMemberships.project')
                ->when(trim($this->search) !== '', fn ($query) => $query->whereAny(['name', 'email', 'phone'], 'like', $term))
                ->when($this->status === 'aktif', fn ($query) => $query->where('is_active', true))
                ->when($this->status === 'nonaktif', fn ($query) => $query->where('is_active', false))
                ->orderBy('name')
                ->paginate(20),
        ])->title('Pengguna');
    }
}
