<?php

namespace App\Core\Reporting\Livewire;

use App\Core\Catalog\Models\ItemCategory;
use App\Core\Costing\Actions\CalculatePrices;
use App\Core\Costing\CostSources;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Actions\IssueReport;
use App\Core\Reporting\Models\IssuedReport;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportCatalog;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Prints the reports of a project. A report is prepared first. Then the user chooses the version, each
 * time again, because a default would sooner or later send the internal one to a client.
 */
class ReportIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    #[Locked]
    public Project $project;

    public string $report = '';

    public string $from = '';

    public string $until = '';

    public string $category = '';

    public string $search = '';

    /** The report on the screen. Fields that were changed afterwards do not count until it is prepared again. */
    #[Locked]
    public string $prepared = '';

    /** @var array<string, string> */
    #[Locked]
    public array $query = [];

    #[Locked]
    public ?int $replaces = null;

    public function mount(Request $request, ReportCatalog $catalog): void
    {
        $reports = $catalog->for(auth()->user(), $this->project);
        abort_if($reports === [], 404);

        $asked = $request->query('laporan');
        $this->report = is_string($asked) ? $asked : '';
        $filter = isset($reports[$this->report]) ? $reports[$this->report]->filter($request->query()) : ReportFilter::fromQuery($request->query());
        $this->from = $filter?->from->toDateString() ?? today()->startOfMonth()->toDateString();
        $this->until = $filter?->until->toDateString() ?? today()->toDateString();
        $this->category = (string) $filter?->categoryId;
        $this->search = (string) $filter?->search;

        if (! isset($reports[$this->report])) {
            $this->report = count($reports) === 1 ? (string) array_key_first($reports) : '';
        } elseif ($filter !== null) {
            $this->prepared = $this->report;
            $this->query = $filter->toQuery();
            $this->replaces = $this->revisable($request->integer('revisi'))?->id;
        }
    }

    public function prepare(ReportCatalog $catalog): void
    {
        $reports = $catalog->for(auth()->user(), $this->project);
        $this->validate([
            'report' => ['required', 'in:'.implode(',', array_keys($reports))],
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ], [
            'report.required' => 'Pilih laporannya dulu.',
            'until.after_or_equal' => 'Tanggal akhir tidak bisa sebelum tanggal awal.',
            'date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['report' => 'laporan', 'from' => 'tanggal awal', 'until' => 'tanggal akhir', 'search' => 'nama atau kode']);

        $filter = $reports[$this->report]->filter(['dari' => $this->from, 'sampai' => $this->until, 'kategori' => $this->category, 'cari' => $this->search]);

        $this->open(['laporan' => $this->report, ...$filter?->toQuery() ?? []]);
    }

    public function issue(IssueReport $issue): void
    {
        [$report, $filter] = $this->preparedReport();
        abort_if($report === null || $filter === null, 404);

        $issued = $issue->handle(auth()->user(), $report, $this->project, $filter, $this->replaces === null ? null : $this->revisable($this->replaces));

        session()->flash('toast', "{$issued->number} diterbitkan. Berkasnya ada di daftar di bawah.");
        $this->open(['laporan' => $this->prepared, ...$this->query]);
    }

    public function calculateMissing(CalculatePrices $calculate): void
    {
        [$report, $filter] = $this->pricedReport();
        $priced = $calculate->missing(auth()->user(), $this->project, $report->pricedModules(), $filter);

        $this->toast($priced === 0
            ? 'Belum ada margin yang berlaku pada tanggal biayanya. Atur margin dengan tanggal mulai yang lebih awal.'
            : "{$priced} biaya sudah punya harga klien.");
    }

    public function calculateAgain(CalculatePrices $calculate): void
    {
        [$report, $filter] = $this->pricedReport();
        $priced = $calculate->again(auth()->user(), $this->project, $report->pricedModules(), $filter);

        $this->toast("Harga klien untuk {$priced} biaya dihitung ulang.");
    }

    public function render(ReportCatalog $catalog, ReportPrinter $printer, CostSources $sources): View
    {
        $user = auth()->user();
        $reports = $catalog->for($user, $this->project);
        abort_if($reports === [], 404);

        [$report, $filter] = $this->preparedReport();
        $unpriced = $report === null || $filter === null ? [] : $printer->countUnpriced($report, $this->project, $filter);
        $issuable = array_keys(array_filter($reports, fn (Report $option): bool => $option->isAllowed($user, $this->project, ReportVersion::External)));

        return view('reports.index', [
            'reports' => $reports,
            'byCategory' => array_keys(array_filter($reports, fn (Report $option): bool => $option->hasCategories())),
            'bySearch' => array_keys(array_filter($reports, fn (Report $option): bool => $option->hasSearch())),
            'categories' => ItemCategory::query()->orderBy('name')->get(['id', 'name']),
            'current' => $report,
            'filter' => $filter,
            'obstacles' => $report === null || $filter === null ? [] : $this->obstacles($report, $filter, $printer),
            'offersSheet' => $report !== null && $filter !== null && $printer->fitsInSheet($report, $this->project, $filter),
            'unpriced' => array_sum($unpriced),
            'unpricedModules' => array_map(fn (string $module): string => $sources->nameOf($module), array_keys($unpriced)),
            'showsPrices' => $report !== null && $report->pricedModules() !== [] && $user->can('client-prices.view', $this->project),
            'canPrice' => $user->can('client-prices.manage', $this->project),
            'revised' => $this->replaces === null ? null : IssuedReport::query()->find($this->replaces),
            'canIssue' => $issuable !== [],
            'issued' => IssuedReport::query()
                ->whereBelongsTo($this->project)
                ->whereIn('report', $issuable)
                ->with('issuer', 'replaces', 'replacedBy', 'category')
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->paginate(20),
        ])->title('Laporan');
    }

    /**
     * @return array<string, ?string> what stands in the way of the PDF, for each version that the user may print
     */
    private function obstacles(Report $report, ReportFilter $filter, ReportPrinter $printer): array
    {
        $obstacles = [];

        foreach (ReportVersion::cases() as $version) {
            if ($report->isAllowed(auth()->user(), $this->project, $version)) {
                $obstacles[$version->value] = $printer->obstacle($report, $version, $this->project, $filter);
            }
        }

        return $obstacles;
    }

    /**
     * @return array{?Report, ?ReportFilter}
     */
    private function preparedReport(): array
    {
        $report = app(ReportCatalog::class)->for(auth()->user(), $this->project)[$this->prepared] ?? null;

        return [$report, $report?->filter($this->query)];
    }

    /**
     * @return array{Report, ReportFilter}
     */
    private function pricedReport(): array
    {
        [$report, $filter] = $this->preparedReport();
        abort_if($report === null || $filter === null || $report->pricedModules() === [], 404);

        return [$report, $filter];
    }

    /**
     * An issued PDF of this report that has no revision yet.
     */
    private function revisable(int $id): ?IssuedReport
    {
        return IssuedReport::query()
            ->whereBelongsTo($this->project)
            ->where('report', $this->prepared)
            ->whereDoesntHave('replacedBy')
            ->find($id);
    }

    /**
     * The address holds everything, so a prepared report can be opened again or shared with a colleague.
     *
     * @param  array<string, string>  $query
     */
    private function open(array $query): void
    {
        $this->redirectRoute('projects.reports.index', [$this->project, ...$query]);
    }
}
