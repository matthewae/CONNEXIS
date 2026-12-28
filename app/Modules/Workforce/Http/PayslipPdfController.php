<?php

namespace App\Modules\Workforce\Http;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Reporting\PdfRenderer;
use App\Http\Controllers\Controller;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\Queries\Payslips;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;

class PayslipPdfController extends Controller
{
    /**
     * The payslip of one worker, or all payslips of the period to cut apart. They exist only after
     * approval, so that nobody receives an amount that may still change.
     */
    public function __invoke(Project $project, PayrollPeriod $period, Payslips $payslips, PdfRenderer $pdf, CompanyProfile $company, ?Worker $worker = null): Response
    {
        abort_unless($period->project_id === $project->id && $period->status === PayrollStatus::Approved, 404);

        $slips = $payslips->of($period)->payslips
            ->when($worker !== null, fn (Collection $slips): Collection => $slips->filter(fn (Payslip $payslip): bool => $payslip->worker_id === $worker?->id));
        abort_if($slips->isEmpty(), 404);

        return PdfRenderer::response($pdf->render('workforce::pdf.payslips', [
            'title' => $worker === null ? "Slip upah {$period->number}" : "Slip upah {$worker->name}",
            'company' => $company,
            'project' => $project,
            'period' => $period,
            'payslips' => $slips->load('attendances', 'overtime.assignment'),
        ], footer: "Slip upah {$period->number}"), "slip upah {$period->number} {$worker?->name}");
    }
}
