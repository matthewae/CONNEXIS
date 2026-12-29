<?php

namespace App\Modules\Inventory\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Lets purchasing put goods into stock. Call it inside the transaction of the purchase and after its
 * permission check, so that the purchase and the stock are stored together or not at all.
 */
interface StockRecorder
{
    public function receive(User $actor, Model $source, StockReceipt $receipt): void;

    /**
     * Take back everything the source has moved. Fails when part of the goods is already used.
     */
    public function reverse(User $actor, Model $source): void;
}
