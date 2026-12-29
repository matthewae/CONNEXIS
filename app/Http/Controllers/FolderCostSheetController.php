<?php

namespace App\Http\Controllers;

use App\Core\Costing\FolderCosts;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\SheetExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FolderCostSheetController extends Controller
{
    public function __invoke(Request $request, ProjectFolder $folder, FolderCosts $costs, Excel $excel): BinaryFileResponse
    {
        $projects = $costs->projects($request->user(), $folder);
        $filter = ReportFilter::fromQuery($request->query());
        abort_if($projects->isEmpty() || $filter === null || $costs->countEntries($projects, $filter) > ReportPrinter::MAX_SHEET_ROWS, 404);

        return $excel->download(
            new SheetExport($costs->sheet($projects, $filter), 'Rekap biaya folder proyek', "{$folder->name}, {$filter->period()}"),
            FolderCostPdfController::fileName($folder, $filter, 'xlsx'),
            Excel::XLSX,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
