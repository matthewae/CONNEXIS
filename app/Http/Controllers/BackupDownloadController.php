<?php

namespace App\Http\Controllers;

use App\Core\Audit\AuditTrail;
use App\Core\Backup\BackupStore;
use App\Core\Support\BusinessRuleViolation;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupDownloadController extends Controller
{
    /**
     * Send a backup. Only encrypted ones may leave the server.
     */
    public function __invoke(string $name, BackupStore $backups, AuditTrail $audit): BinaryFileResponse
    {
        try {
            $path = $backups->path($name);
        } catch (BusinessRuleViolation) {
            abort(404);
        }

        abort_unless($backups->isEncrypted($path), 403);

        $audit->record('downloaded', 'backup', null, $name);

        return response()->download($path, $name, ['Cache-Control' => 'private, no-store']);
    }
}
