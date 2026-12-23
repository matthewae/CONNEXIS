<?php

namespace App\Http\Controllers;

use App\Core\Reporting\PdfRenderer;
use App\Core\System\AppVersion;
use App\Core\System\ServerChecks;
use Illuminate\Http\Response;

class ServerReportController extends Controller
{
    /**
     * The result of the server page as a PDF, which also proves that PDF files can be made here.
     */
    public function __invoke(ServerChecks $checks, PdfRenderer $pdf): Response
    {
        return PdfRenderer::response($pdf->render('pdf.server-check', [
            'checks' => $checks->all(),
            'version' => AppVersion::current(),
        ]), 'pemeriksaan-server');
    }
}
