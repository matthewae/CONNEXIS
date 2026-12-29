<?php

namespace App\Core\Documents\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Models\Document;

final class ApplyApprovalToDocument
{
    public function handle(ApprovalCompleted $event): void
    {
        $document = $event->request->approvable;

        if (! $document instanceof Document) {
            return;
        }

        $document->update(['status' => match ($event->request->status) {
            ApprovalStatus::Approved => DocumentStatus::Approved,
            ApprovalStatus::Rejected => DocumentStatus::Rejected,
            ApprovalStatus::Withdrawn, ApprovalStatus::Pending => DocumentStatus::Draft,
        }]);
    }
}
