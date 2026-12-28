<?php

namespace App\Modules\Equipment\Listeners;

use App\Modules\Equipment\Actions\CancelMovement;
use App\Modules\Procurement\Events\GoodsReceiptCancelled;

final class CancelPurchasedUnits
{
    public function __construct(private readonly CancelMovement $cancel) {}

    public function handle(GoodsReceiptCancelled $event): void
    {
        $this->cancel->forReceipt($event->actor, $event->receiptItemIds, $event->reason);
    }
}
