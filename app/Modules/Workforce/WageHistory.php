<?php

namespace App\Modules\Workforce;

use App\Core\Audit\AuditTrail;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\PayrollPeriod;
use Illuminate\Support\Carbon;

/**
 * Writes down every step of a cash advance and of a payroll period.
 */
final class WageHistory
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(CashAdvance|PayrollPeriod $subject, string $action, array $before = [], array $after = [], ?string $note = null): void
    {
        $dates = fn (array $values): array => array_map(fn (mixed $value): mixed => $value instanceof Carbon ? $value->toDateString() : $value, $values);

        $this->audit->record($action, $subject->getMorphClass(), $subject->id, $subject->number, $dates($before), $dates($after),
            $subject->project_id, $note, $subject->auditVisibleWith());
    }
}
