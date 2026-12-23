<?php

namespace App\Core\Catalog\Livewire;

use App\Core\Catalog\Models\Vendor;
use App\Core\Catalog\VendorType;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class VendorIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'jenis')]
    public string $filter_type = '';

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $type = '';

    public string $contact_name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $tax_number = '';

    public string $notes = '';

    public bool $is_active = true;

    public function filter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('catalog.manage');
        $this->resetForm();
        $this->dispatch('open-dialog', name: 'vendor');
    }

    public function edit(int $id): void
    {
        $this->authorize('catalog.manage');
        $this->resetForm();

        $vendor = Vendor::query()->findOrFail($id);

        $this->editingId = $vendor->id;
        $this->fill([
            'name' => $vendor->name,
            'type' => $vendor->type->value,
            'contact_name' => (string) $vendor->contact_name,
            'phone' => (string) $vendor->phone,
            'email' => (string) $vendor->email,
            'address' => (string) $vendor->address,
            'tax_number' => (string) $vendor->tax_number,
            'notes' => (string) $vendor->notes,
            'is_active' => $vendor->is_active,
        ]);
        $this->dispatch('open-dialog', name: 'vendor');
    }

    public function save(): void
    {
        $this->authorize('catalog.manage');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('vendors')->ignore($this->editingId)],
            'type' => ['required', Rule::enum(VendorType::class)],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9.\- ]+$/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], ['tax_number.regex' => 'NPWP hanya berisi angka, titik, dan tanda hubung.'], ['tax_number' => 'NPWP', 'notes' => 'catatan']);

        $vendor = $this->editingId === null ? new Vendor : Vendor::query()->findOrFail($this->editingId);
        $vendor->fill(array_map(fn (string|bool $value): string|bool|null => $value === '' ? null : $value, $data))->save();

        $this->dispatch('close-dialog', name: 'vendor');
        $this->toast("{$vendor->name} disimpan.");
        $this->resetForm();
    }

    public function render(): View
    {
        $this->authorize('open-catalog');

        return view('catalog.vendors', [
            'canManage' => auth()->user()->can('catalog.manage'),
            'types' => VendorType::cases(),
            'isFiltered' => trim($this->search).$this->filter_type !== '',
            'vendors' => Vendor::query()
                ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.addcslashes(trim($this->search), '%_\\').'%'))
                ->when(VendorType::tryFrom($this->filter_type), fn ($query, VendorType $type) => $query->where('type', $type))
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->paginate(20),
        ])->title('Vendor');
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'type', 'contact_name', 'phone', 'email', 'address', 'tax_number', 'notes', 'is_active');
        $this->resetValidation();
    }
}
