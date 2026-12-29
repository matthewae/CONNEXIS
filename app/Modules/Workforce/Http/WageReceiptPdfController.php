<?php

namespace App\Modules\Workforce\Http;

use App\Core\Approval\ApprovalSignatures;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Reporting\PdfRenderer;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Http\Controllers\Controller;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\Queries\Payslips;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WageReceiptPdfController extends Controller
{
    /**
     * The list on which every worker signs for the wage of one week. It shows the wages of all of them,
     * so it stays in the company.
     */
    public function __invoke(Project $project, PayrollPeriod $period, Payslips $payslips, PdfRenderer $pdf, CompanyProfile $company, ApprovalSignatures $signatures): Response
    {
        abort_unless($period->project_id === $project->id && $period->status === PayrollStatus::Approved, 404);

        $sheet = $payslips->of($period);
        $sheet->payslips->load('attendances');

        return PdfRenderer::file($pdf->render('workforce::pdf.wage-receipt', [
            'title' => "Tanda terima upah {$period->number}",
            'company' => $company,
            'project' => $project,
            'period' => $period->load('author'),
            'sheet' => $sheet,
            'approvals' => $signatures->of($period),
            'mark' => ReportPrinter::INTERNAL_MARK,
        ], isLandscape: true, footer: ReportPrinter::INTERNAL_MARK, isWarning: true),
            ReportVersion::Internal->filePrefix().'_tanda-terima-upah_'.Str::upper(Str::slug(str_replace('/', '-', $period->number))).'.pdf');
    }
}
