<?php

namespace App\Modules\Equipment\Listeners;

use App\Modules\Equipment\Actions\RegisterUnits;
use App\Modules\Procurement\Events\GoodsReceived;

final class RegisterPurchasedUnits
{
    public function __construct(private readonly RegisterUnits $register) {}

    public function handle(GoodsReceived $event): void
    {
        $this->register->fromPurchase($event);
    }
}
