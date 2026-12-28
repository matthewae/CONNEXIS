<?php

namespace App\Modules\Workforce;

use App\Core\Costing\CostLabel;
use App\Core\Costing\CostSource;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Core\Settings\Settings;
use App\Modules\Workforce\Queries\UnpaidWork;

final class WorkforceCostSource implements CostSource
{
    public const PAID_LEAVE = 'izin atau sakit yang dibayar';

    public function __construct(
        private readonly UnpaidWork $work,
        private readonly Settings $settings,
    ) {}

    public function label(string $description): array
    {
        $label = CostLabel::split($description);

        return $label['unit'] === self::PAID_LEAVE ? ['name' => $description, 'unit' => 'hari'] : $label;
    }

    public function timing(): string
    {
        return 'Tenaga kerja masuk pada hari terakhir minggu kerjanya.';
    }

    /**
     * Work becomes a cost when the wages of its week are approved.
     */
    public function gaps(Project $project, ReportFilter $filter): array
    {
        $weeks = $this->work->unapprovedWeeks($project, $filter, (int) $this->settings->get('workforce.payroll.week_start', $project));

        if ($weeks->isEmpty()) {
            return [];
        }

        $first = $weeks->firstOrFail();
        $period = (new ReportFilter($first->toImmutable(), $first->toImmutable()->addDays(6)))->period();

        return [($weeks->count() === 1
            ? "Upah {$period} belum disetujui."
            : "Upah {$weeks->count()} minggu belum disetujui, yang paling awal {$period}.")
            .' Selesaikan dulu di Upah mingguan, atau pilih periode tanpa minggu itu.'];
    }
}
