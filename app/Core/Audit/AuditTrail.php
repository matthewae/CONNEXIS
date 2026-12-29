<?php

namespace App\Core\Audit;

use App\Core\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes the history of sensitive operations.
 *
 * Models that use RecordsChanges write here by themselves. Call this directly only for things
 * a model cannot see, such as a changed list of roles or an opened document.
 */
final class AuditTrail
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        string $action,
        string $subjectType,
        ?int $subjectId,
        string $subjectLabel,
        array $before = [],
        array $after = [],
        ?int $projectId = null,
        ?string $note = null,
        ?string $visibleWith = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'project_id' => $projectId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => Str::limit($subjectLabel, 190),
            'before' => $before === [] ? null : $before,
            'after' => $after === [] ? null : $after,
            'note' => $note,
            'visible_with' => $visibleWith,
            'ip_address' => app()->runningInConsole() ? null : $this->request->ip(),
        ]);
    }
}
