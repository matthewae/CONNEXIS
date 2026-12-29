<?php

namespace App\Core\Costing\Livewire;

use App\Core\Costing\FolderCosts;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Costs of the projects in one folder, of which the reader sees those that they may open.
 */
class FolderCostPage extends Component
{
    #[Locked]
    public ProjectFolder $folder;

    #[Url(as: 'dari')]
    public string $from = '';

    #[Url(as: 'sampai')]
    public string $until = '';

    public function mount(FolderCosts $costs): void
    {
        $projects = $costs->projects(auth()->user(), $this->folder);
        abort_if($projects->isEmpty(), 404);

        $filter = $this->filter() ?? $costs->wholePeriod($projects);
        $this->from = $filter->from->toDateString();
        $this->until = $filter->until->toDateString();
    }

    public function show(): void
    {
        $this->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'until.after_or_equal' => 'Tanggal akhir tidak bisa sebelum tanggal awal.',
            'date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['from' => 'tanggal awal', 'until' => 'tanggal akhir']);
    }

    public function render(FolderCosts $costs): View
    {
        $reader = auth()->user();
        $projects = $costs->projects($reader, $this->folder);
        abort_if($projects->isEmpty(), 404);
        $filter = $this->filter();

        return view('costs.folder', [
            'filter' => $filter,
            'recap' => $filter === null ? null : $costs->recap($projects, $filter),
            'isLimited' => $costs->isLimited($reader),
            'fitsInSheet' => $filter !== null && $costs->countEntries($projects, $filter) <= ReportPrinter::MAX_SHEET_ROWS,
        ])->title("Rekap biaya {$this->folder->name}");
    }

    private function filter(): ?ReportFilter
    {
        return ReportFilter::fromQuery(['dari' => $this->from, 'sampai' => $this->until]);
    }
}
