<?php

namespace App\Core\Approval\Livewire;

use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalCatalog;
use App\Core\Approval\Models\ApprovalRequest;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Everything that waits for the user's decision, and what the user submitted.
 */
class ApprovalIndex extends Component
{
    use WithPagination;

    public function render(ApprovalAuthority $authority, ApprovalCatalog $catalog): View
    {
        return view('approvals.index', [
            'authority' => $authority,
            'catalog' => $catalog,
            'waiting' => $authority->waitingFor(auth()->user()),
            'submitted' => ApprovalRequest::query()
                ->where('submitted_by', auth()->id())
                ->with('project', 'approvable.project')
                ->latest('id')
                ->paginate(15),
        ])->title('Persetujuan');
    }
}
