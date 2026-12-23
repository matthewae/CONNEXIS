<?php

namespace App\Modules\Procurement\Http;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\PdfRenderer;
use App\Http\Controllers\Controller;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\PurchaseOrderType;
use Illuminate\Http\Response;

class PurchaseOrderPdfController extends Controller
{
    /**
     * The order as it goes to the vendor. It exists only after approval.
     */
    public function __invoke(Project $project, PurchaseOrder $order, PdfRenderer $pdf): Response
    {
        abort_unless($order->project_id === $project->id && $order->type === PurchaseOrderType::Order && $order->status->isIssued(), 404);

        $approval = ApprovalRequest::query()
            ->whereMorphedTo('approvable', $order)
            ->where('status', ApprovalStatus::Approved)
            ->with('actions.user')
            ->latest('id')
            ->first();

        return PdfRenderer::response($pdf->render('procurement::pdf.order', [
            'title' => "PO {$order->number}",
            'project' => $project,
            'order' => $order->load('vendor', 'author', 'items.item', 'items.unit'),
            'approvals' => $approval?->actions->where('decision', ApprovalStatus::Approved) ?? collect(),
        ]), "PO {$order->number}");
    }
}
