<?php

namespace App\Core\Approval\Actions;

use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalNotifier;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\AuditTrail;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class DecideApproval
{
    public function __construct(
        private readonly ApprovalAuthority $authority,
        private readonly ApprovalNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  int  $step  the step the user was looking at, so that a double click never approves two steps
     */
    public function approve(User $actor, int $requestId, int $step): ApprovalRequest
    {
        return $this->decide($actor, $requestId, $step, ApprovalStatus::Approved, null);
    }

    public function reject(User $actor, int $requestId, int $step, string $reason): ApprovalRequest
    {
        if (trim($reason) === '') {
            throw new BusinessRuleViolation('Tulis alasan penolakan supaya pengaju tahu apa yang harus diperbaiki.');
        }

        return $this->decide($actor, $requestId, $step, ApprovalStatus::Rejected, trim($reason));
    }

    private function decide(User $actor, int $requestId, int $step, ApprovalStatus $decision, ?string $note): ApprovalRequest
    {
        return DB::transaction(function () use ($actor, $requestId, $step, $decision, $note): ApprovalRequest {
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($requestId);
            $request->load('approvable.project', 'project', 'submitter');

            if ($request->status !== ApprovalStatus::Pending || $request->current_step !== $step) {
                throw new BusinessRuleViolation('Pengajuan ini sudah diproses orang lain. Muat ulang halaman untuk melihat hasilnya.');
            }

            if (! $this->authority->canDecide($actor, $request)) {
                throw new AuthorizationException;
            }

            $request->actions()->create(['step' => $step, 'decision' => $decision, 'user_id' => $actor->id, 'note' => $note]);

            if ($decision === ApprovalStatus::Approved && ! $request->isLastStep()) {
                $request->update(['current_step' => $step + 1, 'current_role_id' => $request->steps[$step]['role_id']]);
                $this->record($request, 'step_approved', ['step' => "{$step} dari ".count($request->steps)]);
                $this->notifier->askForDecision($request);

                return $request;
            }

            $request->update(['status' => $decision, 'current_role_id' => null, 'completed_at' => now()]);
            $this->record($request, $decision->value, [], $note);
            ApprovalCompleted::dispatch($request);
            $this->notifier->tellSubmitter($request, $actor, $note);

            return $request;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(ApprovalRequest $request, string $action, array $details = [], ?string $note = null): void
    {
        $this->audit->record($action, $request->approvable_type, $request->approvable_id, $request->subject_label,
            after: $details, projectId: $request->project_id, note: $note, visibleWith: $request->approvable->auditVisibleWith());
    }
}
