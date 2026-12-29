<?php

namespace App\Http\Controllers;

use App\Core\Costing\FolderCosts;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Reporting\PdfRenderer;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class FolderCostPdfController extends Controller
{
    public function __invoke(Request $request, ProjectFolder $folder, FolderCosts $costs, PdfRenderer $pdf): Response
    {
        $projects = $costs->projects($request->user(), $folder);
        $filter = ReportFilter::fromQuery($request->query());
        abort_if($projects->isEmpty() || $filter === null, 404);

        return PdfRenderer::file($pdf->render('pdf.folder-costs', [
            'title' => 'Rekap biaya folder proyek',
            'folder' => $folder,
            'filter' => $filter,
            'clients' => $projects->pluck('client.name')->unique()->join(', '),
            'recap' => $costs->recap($projects, $filter),
            'limitedTo' => $costs->isLimited($request->user()) ? $request->user()->name : null,
            'mark' => ReportPrinter::INTERNAL_MARK,
        ], isLandscape: true, footer: ReportPrinter::INTERNAL_MARK, isWarning: true), self::fileName($folder, $filter, 'pdf'));
    }

    public static function fileName(ProjectFolder $folder, ReportFilter $filter, string $extension): string
    {
        return implode('_', [
            ReportVersion::Internal->filePrefix(),
            'rekap-biaya-folder',
            Str::slug($folder->name),
            $filter->from->format('Y-m-d'),
            $filter->until->format('Y-m-d'),
        ]).".{$extension}";
    }
}
