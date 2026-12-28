<?php

namespace App\Modules\Workforce;

use App\Modules\Workforce\Models\Payslip;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * All payslips of a period, calculated or stored.
 */
final readonly class PayrollSheet
{
    /**
     * @param  Collection<int, Payslip>  $payslips  by worker, in the order of their names
     * @param  array<int, string>  $problems  by worker, what must be solved before the period can be submitted
     */
    public function __construct(
        public Collection $payslips,
        public array $problems = [],
    ) {}

    public function earnings(): BigDecimal
    {
        return $this->sum(fn (Payslip $payslip): BigDecimal => $payslip->earnings());
    }

    public function otherDeductions(): BigDecimal
    {
        return $this->total('other_deductions');
    }

    public function cashAdvances(): BigDecimal
    {
        return $this->total('cash_advance_deduction');
    }

    public function netPay(): BigDecimal
    {
        return $this->total('net_pay');
    }

    /**
     * @param  string  $column  of the payslips
     */
    public function total(string $column): BigDecimal
    {
        return $this->sum(fn (Payslip $payslip): BigDecimal => BigDecimal::of($payslip->getAttribute($column)));
    }

    public function unpaid(): self
    {
        return new self($this->payslips->whereNull('paid_on'));
    }

    /**
     * Changes when any amount changes, so that nobody submits other amounts than those on the screen.
     */
    public function fingerprint(): string
    {
        return sha1($this->payslips
            ->map(fn (Payslip $payslip): string => "{$payslip->worker_id}:{$payslip->earnings()}:{$payslip->deductions()}:{$payslip->net_pay}")
            ->sort()
            ->implode('|'));
    }

    /**
     * @param  Closure(Payslip): BigDecimal  $amount
     */
    private function sum(Closure $amount): BigDecimal
    {
        return $this->payslips->reduce(fn (BigDecimal $sum, Payslip $payslip): BigDecimal => $sum->plus($amount($payslip)), BigDecimal::zero());
    }
}
