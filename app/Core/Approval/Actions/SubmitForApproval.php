<?php

namespace App\Core\Approval\Actions;

use App\Core\Access\Models\Role;
use App\Core\Approval\Approvable;
use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalCatalog;
use App\Core\Approval\ApprovalNotifier;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\AuditTrail;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Starts an approval. The caller checks that the user may submit and changes the status of the
 * document, inside one transaction with this action.
 */
final class SubmitForApproval
{
    public function __construct(
        private readonly ApprovalCatalog $catalog,
        private readonly ApprovalAuthority $authority,
        private readonly ApprovalNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(User $submitter, Model&Approvable $subject): ApprovalRequest
    {
        $type = $this->catalog->get($subject->approvalType());
        $steps = $this->catalog->steps($type);

        foreach ($steps as $role) {
            if ($this->authority->approversFor($subject, $role->id, $submitter)->isEmpty()) {
                throw new BusinessRuleViolation("Belum ada {$role->label} lain yang bisa menyetujui. Minta administrator menugaskan seseorang ke proyek ini.");
            }
        }

        return DB::transaction(function () use ($submitter, $subject, $type, $steps): ApprovalRequest {
            $isPending = ApprovalRequest::query()->whereMorphedTo('approvable', $subject)->where('status', ApprovalStatus::Pending)->lockForUpdate()->exists();

            if ($isPending) {
                throw new BusinessRuleViolation('Dokumen ini sudah diajukan dan masih menunggu persetujuan.');
            }

            $request = new ApprovalRequest([
                'document_type' => $type->key,
                'subject_label' => Str::limit($subject->approvalLabel(), 190),
                'project_id' => $subject->loadMissing('project')->project->id,
                'submitted_by' => $submitter->id,
                'steps' => $steps->map(fn (Role $role): array => ['role_id' => $role->id, 'role' => $role->label])->values()->all(),
                'current_step' => 1,
                'current_role_id' => $steps->firstOrFail()->id,
                'status' => ApprovalStatus::Pending,
            ]);
            $request->approvable()->associate($subject);
            $request->save();

            $this->audit->record('submitted', $subject->getMorphClass(), $subject->getKey(), $request->subject_label,
                projectId: $request->project_id, visibleWith: $subject->auditVisibleWith());
            $this->notifier->askForDecision($request);

            return $request;
        });
    }
}
