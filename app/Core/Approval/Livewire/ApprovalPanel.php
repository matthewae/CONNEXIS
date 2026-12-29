<?php

namespace App\Core\Approval\Livewire;

use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Approval\Approvable;
use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The approval of one document, for use on the page of that document:
 * <livewire:approvals::approval-panel :subject="$document" />
 */
class ApprovalPanel extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Model $subject;

    public string $reason = '';

    public function approve(int $requestId, int $step, DecideApproval $decide): void
    {
        $request = $decide->approve(auth()->user(), $requestId, $step);

        $this->reload($request->status === ApprovalStatus::Approved ? 'Disetujui.' : "Disetujui. Berikutnya menunggu {$request->currentRoleLabel()}.");
    }

    public function reject(int $requestId, int $step, DecideApproval $decide): void
    {
        $data = $this->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan']);

        $decide->reject(auth()->user(), $requestId, $step, $data['reason']);

        $this->reload('Ditolak. Pengaju sudah diberi tahu.');
    }

    public function withdraw(int $requestId, WithdrawApproval $withdraw): void
    {
        $withdraw->handle(auth()->user(), $requestId);

        $this->reload('Pengajuan ditarik.');
    }

    public function render(ApprovalAuthority $authority): View
    {
        $user = auth()->user();
        abort_unless($this->subject instanceof Approvable && $this->subject->canBeOpenedBy($user), 404);

        $requests = ApprovalRequest::query()
            ->whereMorphedTo('approvable', $this->subject)
            ->with('submitter', 'project', 'actions.user', 'approvable.project')
            ->latest('id')
            ->get();
        $latest = $requests->first();

        return view('approvals.panel', [
            'latest' => $latest,
            'earlier' => $requests->skip(1),
            'canDecide' => $latest !== null && $authority->canDecide($user, $latest),
            'canWithdraw' => $latest?->status === ApprovalStatus::Pending && $latest->submitted_by === $user->id,
        ]);
    }

    private function reload(string $message): void
    {
        abort_unless($this->subject instanceof Approvable, 404);

        session()->flash('toast', $message);
        $this->redirect($this->subject->approvalUrl());
    }
}
