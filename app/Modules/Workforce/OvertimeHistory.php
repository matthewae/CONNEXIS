<?php

namespace App\Modules\Workforce;

use App\Core\Audit\AuditTrail;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;

/**
 * Writes down who chose whom, and why.
 */
final class OvertimeHistory
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(OvertimeAssignment $assignment, string $action, array $before = [], array $after = [], ?string $note = null): void
    {
        $this->audit->record($action, $assignment->getMorphClass(), $assignment->id, $assignment->number, $before, $after,
            $assignment->project_id, $note, $assignment->auditVisibleWith());
    }

    /**
     * @param  iterable<OvertimeCandidate>  $candidates
     * @return list<string>
     */
    public static function names(iterable $candidates): array
    {
        $names = [];

        foreach ($candidates as $candidate) {
            $names[] = $candidate->loadMissing('worker')->worker->auditLabel();
        }

        return $names;
    }
}
