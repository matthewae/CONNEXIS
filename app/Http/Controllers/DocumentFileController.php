<?php

namespace App\Http\Controllers;

use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFiles;
use App\Core\Documents\Models\Document;
use App\Core\Projects\Models\Project;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentFileController extends Controller
{
    /**
     * Send a file from the private disk. A document the user may not open looks like a missing one.
     */
    public function __invoke(Request $request, Project $project, Document $document, int $version, DocumentAccess $access, DocumentFiles $files): BinaryFileResponse
    {
        abort_unless($document->project_id === $project->id, 404);

        $file = $document->versions()->with('document')->where('version', $version)->firstOrFail();
        abort_unless($access->canOpenFile($request->user(), $document, $file), 404);

        if ($document->confidentiality === DocumentConfidentiality::PersonalData) {
            $document->recordAudit('opened', after: ['version' => $version]);
        }

        return $files->response($file, $request->boolean('unduh'));
    }
}
