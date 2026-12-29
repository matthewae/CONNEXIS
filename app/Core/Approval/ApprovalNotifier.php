<?php

namespace App\Core\Approval;

use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Notifications\UserNotice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tells approvers that something waits for them, and the submitter how it ended. Nothing is sent
 * when the database transaction fails.
 */
final class ApprovalNotifier
{
    public function __construct(private readonly ApprovalAuthority $authority) {}

    public function askForDecision(ApprovalRequest $request): void
    {
        $approvers = $this->authority->approversFor($request->approvable, (int) $request->current_role_id, $request->submitter);
        $notice = new UserNotice(
            "{$request->subject_label} menunggu persetujuan Anda",
            "Diajukan {$request->submitter->name} di {$request->project->name}.",
            $request->approvable->approvalUrl(),
        );

        DB::afterCommit(fn () => Notification::send($approvers, $notice));
    }

    public function tellSubmitter(ApprovalRequest $request, User $decidedBy, ?string $note): void
    {
        $notice = new UserNotice(
            $request->subject_label.($request->status === ApprovalStatus::Approved ? ' disetujui' : ' ditolak'),
            $note === null ? "Diputuskan {$decidedBy->name}." : "Diputuskan {$decidedBy->name}. Catatan: {$note}",
            $request->approvable->approvalUrl(),
        );

        DB::afterCommit(fn () => $request->submitter->notify($notice));
    }
}
