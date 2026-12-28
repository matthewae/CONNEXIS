<?php

namespace App\Modules\Logistics;

use App\Core\Costing\CostLabel;
use App\Core\Costing\CostSource;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Logistics\Models\TransportOrder;

final class LogisticsCostSource implements CostSource
{
    public function label(string $description): array
    {
        return CostLabel::split($description);
    }

    public function timing(): string
    {
        return 'Angkutan masuk pada tanggal selesai diangkut.';
    }

    /**
     * An approved order whose day has come may have been carried out without anyone recording the quantity.
     */
    public function gaps(Project $project, ReportFilter $filter): array
    {
        $open = TransportOrder::query()
            ->whereBelongsTo($project)
            ->where('status', TransportStatus::Approved)
            ->whereDate('transported_on', '>=', $filter->from)
            ->whereDate('transported_on', '<=', $filter->until->min(today()))
            ->orderBy('transported_on')
            ->orderBy('id')
            ->pluck('number');

        return match ($open->count()) {
            0 => [],
            1 => ["Volume angkutan {$open->first()} belum dicatat. Catat dulu, atau batalkan ordernya."],
            default => ["Volume {$open->count()} order angkutan belum dicatat, mulai dari {$open->first()}. Catat dulu, atau batalkan ordernya."],
        };
    }
}
