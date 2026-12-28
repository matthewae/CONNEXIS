<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportCatalog;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\OpenPayroll;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Queries\UnpaidWork;
use App\Modules\Workforce\Reports\PayrollReport;
use App\Modules\Workforce\WorkDate;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class PayrollIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    #[Locked]
    public Project $project;

    public function open(string $date, OpenPayroll $open): void
    {
        $day = WorkDate::parse($date) ?? throw new BusinessRuleViolation('Tanggal ini tidak dikenal. Muat ulang halaman.');
        $period = $open->handle(auth()->user(), $this->project, $day);

        $this->redirectRoute('workforce.payroll.show', [$this->project, $period]);
    }

    public function render(WorkerAccess $access, UnpaidWork $work, Settings $settings, ReportCatalog $reports): View
    {
        return view('workforce::payroll.index', [
            'weeks' => $work->weeks($this->project, (int) $settings->get('workforce.payroll.week_start', $this->project)),
            'periods' => PayrollPeriod::query()
                ->whereBelongsTo($this->project)
                ->withTotals()
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->paginate(20),
            'canManage' => $access->holds(auth()->user(), WorkerAccess::SET_WAGES, $this->project),
            'canPrint' => isset($reports->for(auth()->user(), $this->project)[PayrollReport::KEY]),
        ])->title('Upah mingguan');
    }
}
