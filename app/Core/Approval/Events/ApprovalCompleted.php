<?php

namespace App\Core\Approval\Events;

use App\Core\Approval\Models\ApprovalRequest;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A request was approved by everyone, rejected, or withdrawn.
 *
 * It is sent inside the database transaction of the decision. The owner of the document changes its
 * own status in a listener that must not be queued, so that both are stored or neither is.
 */
final class ApprovalCompleted
{
    use Dispatchable;

    public function __construct(public readonly ApprovalRequest $request) {}
}
