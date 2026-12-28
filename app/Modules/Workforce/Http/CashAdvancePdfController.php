<?php

namespace App\Modules\Workforce\Http;

use App\Core\Approval\ApprovalSignatures;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Reporting\PdfRenderer;
use App\Core\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;
use Illuminate\Http\Response;

class CashAdvancePdfController extends Controller
{
    /**
     * The receipt that a worker signs for a cash advance. It exists only after approval.
     */
    public function __invoke(Project $project, CashAdvance $advance, PdfRenderer $pdf, CompanyProfile $company, ApprovalSignatures $signatures, Settings $settings): Response
    {
        abort_unless($advance->project_id === $project->id && in_array($advance->status, [CashAdvanceStatus::Approved, CashAdvanceStatus::Paid], true), 404);

        return PdfRenderer::response($pdf->render('workforce::pdf.cash-advance-receipt', [
            'title' => "Tanda terima kasbon {$advance->number}",
            'company' => $company,
            'project' => $project,
            'advance' => $advance->load('worker.position', 'payer'),
            'cap' => (string) $settings->get('workforce.cash_advance.deduction_cap', $project),
            'approvals' => $signatures->of($advance),
        ], footer: "Kasbon {$advance->number}"), "kasbon {$advance->number}");
    }
}
