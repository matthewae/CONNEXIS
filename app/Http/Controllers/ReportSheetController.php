<?php

namespace App\Http\Controllers;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportCatalog;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportSheetController extends Controller
{
    /**
     * Excel exists only as an internal version.
     */
    public function __invoke(Request $request, Project $project, string $report, ReportCatalog $catalog, ReportPrinter $printer, Excel $excel): BinaryFileResponse|RedirectResponse
    {
        $found = $catalog->find($request->user(), $project, $report, ReportVersion::Internal) ?? abort(404);
        $filter = ReportFilter::fromQuery($request->query()) ?? abort(404);

        if (! $printer->fitsInSheet($found, $project, $filter)) {
            return to_route('projects.reports.index', [$project, 'laporan' => $report, ...$filter->toQuery()]);
        }

        return $excel->download(
            new SheetExport($found->sheet($request->user(), $project, $filter), $found->title(), "{$project->name} ({$project->code}), {$filter->period()}"),
            $printer->fileName($found, ReportVersion::Internal, $project, $filter, 'xlsx'),
            Excel::XLSX,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
