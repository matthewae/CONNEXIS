<?php

namespace App\Modules\Equipment\Http;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\PdfRenderer;
use App\Http\Controllers\Controller;
use App\Modules\Equipment\Models\EquipmentMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MovementPdfController extends Controller
{
    /**
     * The handover report that both sides sign. It names no prices, because workers and vendors read it.
     *
     * @param  Project  $project  an empty one on the pages of the store
     */
    public function __invoke(Request $request, PdfRenderer $pdf, Project $project, EquipmentMovement $movement): Response
    {
        $project = $project->exists ? $project : null;

        abort_unless($movement->isShownIn($project) && ! $movement->isCancelled() && $movement->canBeOpenedBy($request->user()), 404);

        return PdfRenderer::response($pdf->render('equipment::pdf.movement', [
            'title' => $movement->number,
            'project' => $project,
            'movement' => $movement->load('fromProject', 'toProject', 'author'),
            'lines' => $movement->items()->with('unit.item')->get(),
        ]), $movement->number);
    }
}
