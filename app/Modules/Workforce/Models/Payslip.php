<?php

namespace App\Modules\Workforce\Models;

use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What one worker receives for one period, with everything it is made of.
 *
 * PayrollCalculator makes payslips that are not stored yet, and fills the same relations. PayrollWriter
 * stores them when the period is submitted.
 *
 * @property int $id
 * @property int $payroll_period_id
 * @property int $worker_id
 * @property string $attendance_earnings
 * @property string $overtime_earnings
 * @property string $other_earnings
 * @property string $other_deductions
 * @property string $cash_advance_cap percentage of the earnings, as it was for this period
 * @property string $cash_advance_before what the worker owed before this payslip
 * @property string $cash_advance_deduction
 * @property string $net_pay
 * @property ?Carbon $paid_on
 * @property ?int $paid_by
 * @property-read PayrollPeriod $period
 * @property-read Worker $worker
 * @property-read ?User $payer
 * @property-read Collection<int, PayslipLine> $lines
 * @property-read Collection<int, CashAdvanceRepayment> $repayments
 * @property-read Collection<int, Attendance> $attendances
 * @property-read Collection<int, OvertimeCandidate> $overtime
 */
#[Fillable([
    'payroll_period_id', 'worker_id', 'attendance_earnings', 'overtime_earnings', 'other_earnings', 'other_deductions',
    'cash_advance_cap', 'cash_advance_before', 'cash_advance_deduction', 'net_pay', 'paid_on', 'paid_by',
])]
class Payslip extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_earnings' => 'decimal:2',
            'overtime_earnings' => 'decimal:2',
            'other_earnings' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'cash_advance_cap' => 'decimal:2',
            'cash_advance_before' => 'decimal:2',
            'cash_advance_deduction' => 'decimal:2',
            'net_pay' => 'decimal:2',
            'paid_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<PayrollPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @return HasMany<PayslipLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class);
    }

    /**
     * @return HasMany<CashAdvanceRepayment, $this>
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(CashAdvanceRepayment::class);
    }

    /**
     * The days that this payslip pays.
     *
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * The overtime that this payslip pays.
     *
     * @return HasMany<OvertimeCandidate, $this>
     */
    public function overtime(): HasMany
    {
        return $this->hasMany(OvertimeCandidate::class);
    }

    public function earnings(): BigDecimal
    {
        return BigDecimal::of($this->attendance_earnings)->plus($this->overtime_earnings)->plus($this->other_earnings);
    }

    public function deductions(): BigDecimal
    {
        return BigDecimal::of($this->other_deductions)->plus($this->cash_advance_deduction);
    }

    public function cashAdvanceAfter(): BigDecimal
    {
        return BigDecimal::of($this->cash_advance_before)->minus($this->cash_advance_deduction);
    }
}
