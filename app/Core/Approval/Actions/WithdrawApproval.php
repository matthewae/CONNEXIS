<?php

namespace App\Core\Approval\Actions;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\AuditTrail;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Lets the submitter take back a request that has not been decided.
 */
final class WithdrawApproval
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(User $actor, int $requestId): ApprovalRequest
    {
        return DB::transaction(function () use ($actor, $requestId): ApprovalRequest {
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($requestId);
            $request->load('approvable');

            if ($request->submitted_by !== $actor->id) {
                throw new AuthorizationException;
            }

            if ($request->status !== ApprovalStatus::Pending) {
                throw new BusinessRuleViolation('Pengajuan ini sudah diputuskan, jadi tidak bisa ditarik.');
            }

            $request->actions()->create(['step' => $request->current_step, 'decision' => ApprovalStatus::Withdrawn, 'user_id' => $actor->id]);
            $request->update(['status' => ApprovalStatus::Withdrawn, 'current_role_id' => null, 'completed_at' => now()]);
            $this->audit->record('withdrawn', $request->approvable_type, $request->approvable_id, $request->subject_label,
                projectId: $request->project_id, visibleWith: $request->approvable->auditVisibleWith());
            ApprovalCompleted::dispatch($request);

            return $request;
        });
    }
}
