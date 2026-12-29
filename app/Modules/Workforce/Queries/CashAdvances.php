<?php

namespace App\Modules\Workforce\Queries;

use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * What workers still owe, on every project together. Do not name other projects, because the user may
 * not know them.
 */
final class CashAdvances
{
    /**
     * Advances that are not repaid yet, those that were paid first at the top.
     *
     * @param  list<int>  $workerIds
     * @param  ?Carbon  $paidUntil  leaves out what was paid after this date
     * @return Collection<int, CashAdvance>
     */
    public function open(array $workerIds, ?Carbon $paidUntil = null): Collection
    {
        return CashAdvance::query()
            ->withRepaid()
            ->whereIn('worker_id', $workerIds)
            ->where('status', CashAdvanceStatus::Paid)
            ->when($paidUntil, fn ($query, Carbon $date) => $query->where('paid_on', '<=', $date))
            ->orderBy('paid_on')
            ->orderBy('id')
            ->get()
            ->reject(fn (CashAdvance $advance): bool => $advance->isSettled())
            ->values();
    }

    /**
     * @param  Collection<int, CashAdvance>  $advances
     */
    public static function total(Collection $advances): BigDecimal
    {
        return $advances->reduce(fn (BigDecimal $sum, CashAdvance $advance): BigDecimal => $sum->plus($advance->outstanding()), BigDecimal::zero());
    }
}
