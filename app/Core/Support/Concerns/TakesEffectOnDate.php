<?php

namespace App\Core\Support\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A value that applies from a date until a newer entry replaces it.
 *
 * @property Carbon $effective_from
 *
 * @mixin Model
 */
trait TakesEffectOnDate
{
    /**
     * A change that has not started yet. Only these may be withdrawn, because older ones may
     * already be used by a document.
     */
    public function isScheduled(): bool
    {
        return $this->effective_from->isAfter(today());
    }
}
