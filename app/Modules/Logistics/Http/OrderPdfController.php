<?php

namespace App\Modules\Logistics\Http;

use App\Core\Approval\ApprovalSignatures;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\PdfRenderer;
use App\Http\Controllers\Controller;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderPdfController extends Controller
{
    /**
     * The order as it goes to the carrier, only after approval. A driver gets a paper without rates, and
     * so does everyone who may not print rates.
     */
    public function __invoke(Request $request, Project $project, TransportOrder $order, LogisticsAccess $access, PdfRenderer $pdf, ApprovalSignatures $signatures): Response
    {
        abort_unless($order->project_id === $project->id && $order->status->isIssued(), 404);
        abort_unless($access->canPrint($request->user(), $project), 403);

        $showsRates = ! $request->boolean('tanpa_tarif') && $access->canPrintRates($request->user(), $project);

        return PdfRenderer::response($pdf->render('logistics::pdf.order', [
            'title' => "Order angkutan {$order->number}",
            'project' => $project,
            'order' => $order->load('type', 'vendor', 'author', 'lines.unit'),
            'showsRates' => $showsRates,
            'approvals' => $signatures->of($order),
        ]), "Order angkutan {$order->number}".($showsRates ? '' : ' tanpa tarif'));
    }
}
