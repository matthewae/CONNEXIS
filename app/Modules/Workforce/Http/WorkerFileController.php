<?php

namespace App\Modules\Workforce\Http;

use App\Http\Controllers\Controller;
use App\Modules\Workforce\Actions\WorkerFiles;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WorkerFileController extends Controller
{
    /**
     * Decrypts a file for one viewer and records who opened it. A file the user may not open looks like
     * a missing one.
     */
    public function __invoke(Request $request, Worker $worker, int $file, WorkerAccess $access, WorkerFiles $files): Response
    {
        $record = $worker->files()->findOrFail($file);
        abort_unless($access->canOpenFile($request->user(), $worker, $record), 404);

        return $files->open($request->user(), $worker, $record, $request->boolean('unduh'));
    }
}
