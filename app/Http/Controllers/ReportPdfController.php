<?php

namespace App\Http\Controllers;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\PdfRenderer;
use App\Core\Reporting\ReportCatalog;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReportPdfController extends Controller
{
    /**
     * The internal PDF, or a preview of the external one. The version is part of the address, because
     * nobody should receive one of the two without having asked for it.
     */
    public function __invoke(Request $request, Project $project, string $report, ReportVersion $version, ReportCatalog $catalog, ReportPrinter $printer): Response|RedirectResponse
    {
        $found = $catalog->find($request->user(), $project, $report, $version) ?? abort(404);
        $filter = ReportFilter::fromQuery($request->query()) ?? abort(404);

        // The page of the report explains the reason and offers a way out.
        if ($printer->obstacle($found, $version, $project, $filter) !== null) {
            return to_route('projects.reports.index', [$project, 'laporan' => $report, ...$filter->toQuery()]);
        }

        return PdfRenderer::file(
            $printer->print($request->user(), $found, $version, $project, $filter),
            $printer->fileName($found, $version, $project, $filter),
        );
    }
}
