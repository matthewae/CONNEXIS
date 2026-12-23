<?php

namespace App\Modules\Inventory\Listeners;

use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Modules\Inventory\Actions\PostStockDocument;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\StockDocumentStatus;

/**
 * An approved count changes the stock in the same transaction as the decision.
 */
final class ApplyApproval
{
    public function __construct(private readonly PostStockDocument $post) {}

    public function handle(ApprovalCompleted $event): void
    {
        $document = $event->request->approvable;

        if (! $document instanceof StockDocument) {
            return;
        }

        match ($event->request->status) {
            ApprovalStatus::Approved => $this->post->handle($document),
            ApprovalStatus::Rejected => $document->update(['status' => StockDocumentStatus::Rejected]),
            default => $document->update(['status' => StockDocumentStatus::Cancelled]),
        };
    }
}
