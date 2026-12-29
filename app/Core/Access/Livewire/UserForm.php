<?php

namespace App\Core\Access\Livewire;

use App\Core\Access\Actions\CreateUser;
use App\Core\Access\Actions\IssueTemporaryPassword;
use App\Core\Access\Actions\SetUserActivation;
use App\Core\Access\Actions\UpdateUser;
use App\Core\Access\Models\Role;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UserForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    /** @var list<string> */
    public array $role_ids = [];

    public function mount(?User $user = null): void
    {
        if (! $user?->exists) {
            return;
        }

        $this->user = $user;
        $this->fill([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => (string) $user->phone,
            'role_ids' => array_map(strval(...), $user->roles->modelKeys()),
        ]);
    }

    public function save(CreateUser $create, UpdateUser $update): void
    {
        $this->authorize('users.manage');

        $this->email = Str::lower(trim($this->email));

        $data = $this->validate();
        $roleIds = array_map(intval(...), $data['role_ids']);
        $profile = ['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] === '' ? null : $data['phone']];

        if ($this->user === null) {
            $created = $create->handle(auth()->user(), $profile, $roleIds);
            $this->showPassword($created->user, $created->temporaryPassword, route('users.edit', $created->user));

            return;
        }

        $update->handle(auth()->user(), $this->user, $profile, $roleIds);
        $this->toast('Perubahan akun disimpan.');
    }

    public function issuePassword(IssueTemporaryPassword $issue): void
    {
        $this->authorize('users.manage');

        $this->showPassword($this->user, $issue->handle(auth()->user(), $this->user));
    }

    public function setActive(bool $active, SetUserActivation $activation): void
    {
        $this->authorize('users.manage');

        $activation->handle(auth()->user(), $this->user, $active);

        $this->toast($active ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan.');
    }

    public function render(): View
    {
        return view('access.user-form', [
            'canManage' => auth()->user()->can('users.manage'),
            'isSelf' => $this->user !== null && auth()->user()->is($this->user),
            'roles' => Role::query()->orderByDesc('is_company_only')->orderBy('id')->get(),
            'memberships' => $this->user?->projectMemberships()->with('project', 'role')->get() ?? collect(),
        ])->title($this->user === null ? 'Tambah pengguna' : $this->user->name);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->user)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_ids' => ['array'],
            'role_ids.*' => [Rule::exists('roles', 'id')],
        ];
    }

    /**
     * The password goes to the browser once and is not kept in the state of this page.
     */
    private function showPassword(User $user, #[\SensitiveParameter] string $password, ?string $continueTo = null): void
    {
        $this->dispatch('temporary-password', name: $user->name, email: $user->email, password: $password, continueTo: $continueTo);
    }
}
