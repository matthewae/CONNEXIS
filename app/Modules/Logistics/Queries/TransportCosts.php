<?php

namespace App\Modules\Logistics\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportPayment;
use App\Modules\Logistics\TransportStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * What transport cost a project and how far it is paid, for the company only.
 */
final class TransportCosts
{
    /**
     * Orders that were completed in the period.
     *
     * @return Builder<TransportOrder>
     */
    public function orders(Project $project, ReportFilter $filter): Builder
    {
        return TransportOrder::query()
            ->whereBelongsTo($project)
            ->where('status', TransportStatus::Completed)
            ->whereDate('completed_on', '>=', $filter->from)
            ->whereDate('completed_on', '<=', $filter->until)
            ->orderBy('completed_on')
            ->orderBy('id');
    }

    /**
     * Money that was paid or came back in the period, also for orders that are not completed.
     *
     * @return Builder<TransportPayment>
     */
    public function payments(Project $project, ReportFilter $filter): Builder
    {
        return TransportPayment::query()
            ->whereNull('cancelled_at')
            ->whereHas('order', fn (Builder $orders) => $orders->whereBelongsTo($project))
            ->whereDate('paid_on', '>=', $filter->from)
            ->whereDate('paid_on', '<=', $filter->until)
            ->orderBy('paid_on')
            ->orderBy('id');
    }
}
