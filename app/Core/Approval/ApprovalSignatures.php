<?php

namespace App\Core\Approval;

use App\Core\Approval\Models\ApprovalAction;
use App\Core\Approval\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The people who approved a document, for the places to sign on its printed version.
 */
final class ApprovalSignatures
{
    /**
     * @param  Model&Approvable  $subject
     * @return Collection<int, ApprovalAction> in the order of the steps, or nothing before the approval is complete
     */
    public function of(Model $subject): Collection
    {
        $request = ApprovalRequest::query()
            ->whereMorphedTo('approvable', $subject)
            ->where('status', ApprovalStatus::Approved)
            ->latest('id')
            ->first();

        return $request === null
            ? new Collection
            : $request->actions()->where('decision', ApprovalStatus::Approved)->with('user')->orderBy('step')->get();
    }
}
