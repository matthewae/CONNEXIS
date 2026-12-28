<?php

namespace App\Modules\Procurement\Events;

use App\Core\Projects\Models\Project;
use App\Models\User;

/**
 * A delivery is taken back. It is sent inside the transaction: a listener that fails stops the cancellation.
 */
final readonly class GoodsReceiptCancelled
{
    /**
     * @param  list<int>  $receiptItemIds  every line of the delivery
     */
    public function __construct(
        public User $actor,
        public Project $project,
        public array $receiptItemIds,
        public string $reason,
    ) {}
}
