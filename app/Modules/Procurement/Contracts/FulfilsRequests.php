<?php

namespace App\Modules\Procurement\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A document of another module that delivers requested goods without a purchase, such as a rental.
 * Register the model in the morph map of its module.
 *
 * @phpstan-require-extends Model
 */
interface FulfilsRequests
{
    /**
     * How a reader recognizes the document, for example its number.
     */
    public function fulfilmentLabel(): string;

    /**
     * Path of the page of the document.
     */
    public function fulfilmentUrl(): string;

    public function canBeOpenedBy(User $user): bool;
}
