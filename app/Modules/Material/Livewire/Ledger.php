<?php

namespace App\Modules\Material\Livewire;

use App\Core\Catalog\Models\ItemCategory;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportCatalog;
use App\Modules\Inventory\Contracts\LedgerFilter;
use App\Modules\Inventory\Contracts\StockLedger;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Material\Queries\LedgerSources;
use App\Modules\Material\Reports\StockBookReport;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Buku Material: everything that entered and left, with the stock that remained after it. Nothing can
 * be typed here. The book follows from the transactions.
 */
class Ledger extends Component
{
    use WithPagination;

    #[Locked]
    public Project $project;

    #[Url(as: 'cari')]
    public string $search = '';

    #[Url(as: 'kategori')]
    public string $category = '';

    #[Url(as: 'gudang')]
    public string $warehouse = '';

    #[Url(as: 'dari')]
    public string $from = '';

    #[Url(as: 'sampai')]
    public string $until = '';

    public function filter(): void
    {
        $this->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['until.after_or_equal' => 'Tanggal akhir tidak bisa sebelum tanggal awal.'], ['from' => 'tanggal awal', 'until' => 'tanggal akhir']);

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'category', 'warehouse', 'from', 'until');
        $this->resetValidation();
        $this->resetPage();
    }

    public function render(StockLedger $ledger, WarehouseDirectory $directory, LedgerSources $sources, ReportCatalog $reports): View
    {
        $this->authorize('inventory.view', $this->project);

        $warehouses = $directory->readable(auth()->user(), $this->project);
        $rows = $ledger->details(new LedgerFilter(
            warehouseIds: isset($warehouses[(int) $this->warehouse]) ? [(int) $this->warehouse] : $directory->ofProject($this->project),
            from: $this->date($this->from),
            until: $this->date($this->until),
            search: $this->search,
            categoryId: (int) $this->category ?: null,
        ))->paginate(50);

        return view('material::ledger', [
            'warehouses' => $warehouses,
            'categories' => ItemCategory::query()->orderBy('name')->get(['id', 'name']),
            'isFiltered' => trim($this->search).$this->category.$this->warehouse.$this->from.$this->until !== '',
            'rows' => $rows,
            'canPrint' => isset($reports->for(auth()->user(), $this->project)[StockBookReport::KEY]),
            'links' => $sources->links($rows->items(), auth()->user()),
        ])->title('Buku Material');
    }

    /**
     * The address may hold anything, and an unreadable date must not break the page.
     */
    private function date(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
