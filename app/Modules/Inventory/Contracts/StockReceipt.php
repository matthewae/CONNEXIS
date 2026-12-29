<?php

namespace App\Modules\Inventory\Contracts;

use App\Core\Projects\Models\Project;
use DateTimeInterface;

/**
 * A delivery of purchased goods.
 */
final readonly class StockReceipt
{
    /**
     * @param  list<StockReceiptLine>  $lines
     */
    public function __construct(
        public Project $project,
        public int $warehouseId,
        public string $reference,
        public DateTimeInterface $receivedOn,
        public int $vendorId,
        public array $lines,
    ) {}
}
