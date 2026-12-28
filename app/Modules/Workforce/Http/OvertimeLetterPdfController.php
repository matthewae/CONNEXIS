<?php

namespace App\Modules\Workforce\Http;

use App\Core\Approval\ApprovalSignatures;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Reporting\PdfRenderer;
use App\Http\Controllers\Controller;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OvertimeLetterPdfController extends Controller
{
    /**
     * The order to work overtime (SPKL), on which the workers sign that they agree. It exists only after
     * approval, and it shows the hours that were really worked once they are recorded.
     *
     * Supervisors may print it without the right to export, because they collect the signatures and the
     * letter says nothing that they do not already see.
     */
    public function __invoke(Request $request, Project $project, OvertimeAssignment $overtime, PdfRenderer $pdf, CompanyProfile $company, ApprovalSignatures $signatures): Response
    {
        abort_unless($overtime->project_id === $project->id && $overtime->status->takesHours(), 404);
        abort_unless($request->user()->canAny([WorkerAccess::EXPORT_OVERTIME, WorkerAccess::MANAGE_OVERTIME], $project), 403);

        return PdfRenderer::response($pdf->render('workforce::pdf.overtime-letter', [
            'title' => "SPKL {$overtime->number}",
            'company' => $company,
            'project' => $project,
            'overtime' => $overtime->load('author'),
            'crew' => $overtime->crew()->with('worker.position')->get()
                ->each(fn (OvertimeCandidate $candidate) => $candidate->setRelation('assignment', $overtime)),
            'approvals' => $signatures->of($overtime),
        ], footer: "SPKL {$overtime->number}"), "SPKL {$overtime->number}");
    }
}
