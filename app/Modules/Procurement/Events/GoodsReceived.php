<?php

namespace App\Modules\Procurement\Events;

use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Purchased goods arrived that are followed one by one, so they do not enter the stock. It is sent
 * inside the transaction: a listener that fails stops the whole receipt.
 */
final readonly class GoodsReceived
{
    /**
     * @param  string  $number  of the receipt
     * @param  non-empty-list<ReceivedUnits>  $lines
     */
    public function __construct(
        public User $actor,
        public Project $project,
        public string $number,
        public Carbon $receivedOn,
        public array $lines,
    ) {}
}
