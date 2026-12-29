<?php

namespace App\Modules\Equipment\Http;

use App\Core\Approval\ApprovalSignatures;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\PdfRenderer;
use App\Http\Controllers\Controller;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RentalPdfController extends Controller
{
    /**
     * The order as it goes to the vendor. It exists only after approval and shows the agreed rates, so
     * internal-prices.view is needed as well.
     */
    public function __invoke(Request $request, Project $project, EquipmentRental $rental, PdfRenderer $pdf, ApprovalSignatures $signatures): Response
    {
        abort_unless($rental->project_id === $project->id && $rental->status->isIssued(), 404);
        abort_unless($request->user()->can(EquipmentAccess::SEE_PRICES, $project), 403);

        return PdfRenderer::response($pdf->render('equipment::pdf.rental', [
            'title' => "Pesanan sewa {$rental->number}",
            'project' => $project,
            'rental' => $rental->load('vendor', 'author', 'items.item'),
            'approvals' => $signatures->of($rental),
        ]), "Pesanan sewa {$rental->number}");
    }
}
