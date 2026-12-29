<?php

namespace App\Modules\Inventory\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Inventory\Actions\SaveWarehouse;
use App\Modules\Inventory\Actions\SetMinimumStock;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Queries\WarehouseAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StockIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    #[Locked]
    public Project $project;

    #[Url(as: 'gudang')]
    public string $warehouse_id = '';

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'perlu')]
    public bool $only_low = false;

    #[Locked]
    public ?int $balanceId = null;

    public string $minimum = '';

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public bool $is_central = false;

    public bool $is_active = true;

    public function filter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'only_low');
        $this->resetPage();
    }

    public function editMinimum(int $balanceId, WarehouseAccess $warehouses): void
    {
        $balance = $this->balance($warehouses, $balanceId);

        $this->resetValidation();
        $this->balanceId = $balance->id;
        $this->minimum = $balance->minimum_quantity === null ? '' : IndonesianNumber::format($balance->minimum_quantity);
        $this->dispatch('open-dialog', name: 'minimum');
    }

    public function saveMinimum(SetMinimumStock $setMinimum, WarehouseAccess $warehouses): void
    {
        $data = $this->validate(
            ['minimum' => ['nullable', new IndonesianDecimal(max: '9999999', decimals: 4)]],
            attributes: ['minimum' => 'batas paling sedikit'],
        );

        $setMinimum->handle(auth()->user(), $this->balance($warehouses, (int) $this->balanceId), $data['minimum'] === '' ? null : IndonesianNumber::parse($data['minimum']));

        $this->dispatch('close-dialog', name: 'minimum');
        $this->toast($data['minimum'] === '' ? 'Stok barang ini tidak lagi dipantau.' : 'Batas disimpan. Anda diberi tahu saat stoknya mencapai batas itu.');
    }

    public function createWarehouse(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'is_central', 'is_active');
        $this->dispatch('close-dialog', name: 'warehouses');
        $this->dispatch('open-dialog', name: 'warehouse');
    }

    public function editWarehouse(int $warehouseId, WarehouseAccess $warehouses): void
    {
        $warehouse = $warehouses->visible(auth()->user(), $this->project, 'inventory.manage')->findOrFail($warehouseId);

        $this->resetValidation();
        $this->fill(['editingId' => $warehouse->id, 'name' => $warehouse->name, 'is_active' => $warehouse->is_active]);
        $this->dispatch('close-dialog', name: 'warehouses');
        $this->dispatch('open-dialog', name: 'warehouse');
    }

    public function saveWarehouse(SaveWarehouse $save): void
    {
        $data = $this->validate(
            ['name' => ['required', 'string', 'max:100'], 'is_central' => ['boolean'], 'is_active' => ['boolean']],
            attributes: ['name' => 'nama gudang'],
        );

        if ($this->editingId === null) {
            $save->create(auth()->user(), $data['is_central'] ? null : $this->project, $data['name']);
        } else {
            $save->update(auth()->user(), Warehouse::query()->findOrFail($this->editingId), $data['name'], $data['is_active']);
        }

        $this->dispatch('close-dialog', name: 'warehouse');
        $this->toast("{$data['name']} disimpan.");
    }

    public function render(WarehouseAccess $access): View
    {
        $this->authorize('inventory.view', $this->project);

        $user = auth()->user();
        $warehouses = $access->visible($user, $this->project);
        $selected = $warehouses->find((int) $this->warehouse_id);
        $words = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $stock = StockBalance::query()->whereIn('warehouse_id', $selected === null ? $warehouses->modelKeys() : [$selected->id]);

        return view('inventory::stock', [
            'warehouses' => $warehouses,
            'lowCount' => $this->low($stock->clone())->count(),
            'canManage' => $user->can('inventory.manage', $this->project),
            'canManageCentral' => $user->can('inventory.manage'),
            'manageable' => $access->visible($user, $this->project, 'inventory.manage')->modelKeys(),
            'canSeePrices' => $user->can('internal-prices.view', $this->project),
            'isFiltered' => trim($this->search) !== '' || $this->only_low,
            'editing' => $this->balanceId === null ? null : StockBalance::query()->with('item.unit')->find($this->balanceId),
            'balances' => $stock
                ->where(fn (Builder $query) => $query->where('quantity', '>', 0)->orWhereNotNull('minimum_quantity'))
                ->when($this->only_low, $this->low(...))
                ->when(trim($this->search) !== '', fn (Builder $query) => $query->whereHas('item', fn (Builder $query) => $query->whereLike('name', $words)->orWhereLike('code', $words)))
                ->with('item.unit', 'item.category', 'warehouse')
                ->join('items', 'items.id', '=', 'stock_balances.item_id')
                ->select('stock_balances.*')
                ->orderBy('items.name')
                ->orderBy('stock_balances.warehouse_id')
                ->paginate(30),
        ])->title('Gudang dan stok');
    }

    /**
     * @param  Builder<StockBalance>  $query
     * @return Builder<StockBalance>
     */
    private function low(Builder $query): Builder
    {
        return $query->whereNotNull('minimum_quantity')->whereColumn('quantity', '<=', 'minimum_quantity');
    }

    private function balance(WarehouseAccess $warehouses, int $balanceId): StockBalance
    {
        /** @var Collection<int, Warehouse> $manageable */
        $manageable = $warehouses->visible(auth()->user(), $this->project, 'inventory.manage');

        return StockBalance::query()->whereIn('warehouse_id', $manageable->modelKeys())->findOrFail($balanceId);
    }
}
