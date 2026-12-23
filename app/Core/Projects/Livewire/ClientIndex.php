<?php

namespace App\Core\Projects\Livewire;

use App\Core\Projects\Actions\DeleteClient;
use App\Core\Projects\ClientType;
use App\Core\Projects\Models\Client;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ClientIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $type = '';

    public string $contact_name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public function filter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('clients.manage');
        $this->resetForm();
        $this->dispatch('open-dialog', name: 'client');
    }

    public function edit(int $id): void
    {
        $this->authorize('clients.manage');
        $this->resetForm();

        $client = Client::query()->findOrFail($id);

        $this->editingId = $client->id;
        $this->fill([
            'name' => $client->name,
            'type' => $client->type->value,
            'contact_name' => (string) $client->contact_name,
            'phone' => (string) $client->phone,
            'email' => (string) $client->email,
            'address' => (string) $client->address,
        ]);
        $this->dispatch('open-dialog', name: 'client');
    }

    public function save(): void
    {
        $this->authorize('clients.manage');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('clients')->ignore($this->editingId)],
            'type' => ['required', Rule::enum(ClientType::class)],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $client = $this->editingId === null ? new Client : Client::query()->findOrFail($this->editingId);
        $client->fill(array_map(fn (string $value): ?string => $value === '' ? null : $value, $data))->save();

        $this->dispatch('close-dialog', name: 'client');
        $this->toast("{$this->name} disimpan.");
        $this->resetForm();
    }

    public function delete(int $id, DeleteClient $delete): void
    {
        $this->authorize('clients.manage');

        $client = Client::query()->findOrFail($id);
        $delete->handle($client);

        $this->toast("{$client->name} dihapus.");
    }

    public function render(): View
    {
        return view('projects.clients', [
            'canManage' => auth()->user()->can('clients.manage'),
            'types' => ClientType::cases(),
            'clients' => Client::query()
                ->withCount('projects')
                ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.addcslashes(trim($this->search), '%_\\').'%'))
                ->orderBy('name')
                ->paginate(20),
        ])->title('Pemberi kerja');
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'type', 'contact_name', 'phone', 'email', 'address');
        $this->resetValidation();
    }
}
