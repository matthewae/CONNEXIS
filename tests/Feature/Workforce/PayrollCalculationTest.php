<?php

namespace Tests\Feature\Workforce;

use App\Core\Support\BusinessRuleViolation;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\OpenPayroll;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Models\WorkerRate;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\Queries\UnpaidWork;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayrollCalculationTest extends TestCase
{
    use PaysWages;

    private Worker $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
        $this->budi = $this->mason();
    }

    private function adjust(PayrollPeriod $period, AdjustmentKind $kind, string $amount, string $note = 'Catatan'): void
    {
        app(ChangePayroll::class)->adjust($this->clerk, $period, $this->budi->id, $kind, $amount, $note);
    }

    /**
     * @return array{string, string, string} earnings, cash advance deduction, and net pay
     */
    private function totals(Payslip $payslip): array
    {
        return [(string) $payslip->earnings(), $payslip->cash_advance_deduction, $payslip->net_pay];
    }

    /**
     * The example that the company approved in docs/04-aturan-bisnis.md.
     */
    public function test_a_week_with_overtime_and_a_cash_advance(): void
    {
        $this->attendWeek($this->budi);
        $this->overtime($this->budi, '2026-12-22', 60);
        $this->overtime($this->budi, '2026-12-24', 60);
        $this->advance($this->budi, '600000');

        $slip = $this->slip($this->period(), $this->budi);

        $this->assertSame([['Kehadiran', '6', '900000'], ['Lembur jam pertama', '2', '65029']], $this->lines($slip));
        $this->assertSame('2 jam x 1,5 x Rp21.676,30', $slip->lines->last()?->calculation());
        $this->assertSame(['965029.00', '289508.00', '675521.00'], $this->totals($slip));
        $this->assertSame('310492.00', (string) $slip->cashAdvanceAfter());
    }

    public function test_a_payslip_lists_the_first_hour_of_overtime_before_the_later_hours(): void
    {
        $this->attend($this->budi, '2026-12-22');
        $this->attend($this->budi, '2026-12-23');
        $this->overtime($this->budi, '2026-12-22', 120);
        $this->overtime($this->budi, '2026-12-23', 90);

        $this->assertSame(
            [['Kehadiran', '2', '300000'], ['Lembur jam pertama', '2', '65029'], ['Lembur jam berikutnya', '1.5', '65029']],
            $this->lines($this->slip($this->period(), $this->budi)),
        );
    }

    public function test_half_a_day_earns_half_and_absence_earns_nothing(): void
    {
        $this->attend($this->budi, '2026-12-21', AttendanceStatus::HalfDay);
        $this->attend($this->budi, '2026-12-22', AttendanceStatus::Present);
        $this->attend($this->budi, '2026-12-23', AttendanceStatus::Absent);
        $this->attend($this->budi, '2026-12-24', AttendanceStatus::Sick);

        $this->assertSame([['Kehadiran', '1.5', '225000']], $this->lines($this->slip($this->period(), $this->budi)));
    }

    public function test_sick_days_are_paid_when_the_company_chooses_so_but_not_on_a_holiday(): void
    {
        $this->set('workforce.payroll.paid_leave', 'sick');
        $this->christmas();
        $this->attend($this->budi, '2026-12-24', AttendanceStatus::Sick);
        $this->attend($this->budi, '2026-12-25', AttendanceStatus::Sick);
        $this->attend($this->budi, '2026-12-26', AttendanceStatus::Leave);

        $this->assertSame([['Sakit tetap dibayar', '1', '150000']], $this->lines($this->slip($this->period(), $this->budi)));
    }

    public function test_a_new_rate_or_position_counts_from_its_own_date(): void
    {
        WorkerRate::query()->create(['worker_id' => $this->budi->id, 'daily_rate' => '160000', 'effective_from' => '2026-12-24', 'created_by' => $this->clerk->id]);
        $this->attend($this->budi, '2026-12-23');
        $this->attend($this->budi, '2026-12-24');
        $foreman = Position::query()->firstOrCreate(['name' => 'Mandor']);
        $this->budi->update(['position_id' => $foreman->id]);
        $this->attend($this->budi->refresh(), '2026-12-25');

        $slip = $this->slip($this->period(), $this->budi);

        $this->assertSame(
            [['150000.00', 'Tukang batu'], ['160000.00', 'Tukang batu'], ['160000.00', 'Mandor']],
            $slip->lines->map(fn ($line): array => [$line->rate, $line->position?->name])->all(),
        );
    }

    public function test_work_on_a_holiday_or_rest_day_is_paid_by_the_hour(): void
    {
        $this->christmas();
        $this->attend($this->budi, '2026-12-25');
        $this->attend($this->budi, '2026-12-20');

        // Twice the hourly wage of 21.676,30 for 7 hours, on both days.
        $slip = $this->slip($this->period(), $this->budi);
        $this->assertSame(['14', '606936'], array_slice($this->lines($slip)[0], 1));
        $this->assertSame('606936.00', $slip->attendance_earnings);

        $this->set('workforce.payroll.holiday_work', 'regular');
        $this->assertSame([['Kehadiran', '2', '300000']], $this->lines($this->slip(PayrollPeriod::query()->sole(), $this->budi)));
    }

    public function test_overtime_can_have_a_fixed_rate(): void
    {
        $this->set('workforce.overtime.pay', 'fixed');
        $this->set('workforce.overtime.fixed_rate', 25000);
        $this->attend($this->budi, '2026-12-22');
        $this->overtime($this->budi, '2026-12-22', 150);

        $this->assertSame('62500.00', $this->slip($this->period(), $this->budi)->overtime_earnings);
    }

    public function test_only_finished_overtime_is_paid(): void
    {
        $this->attend($this->budi, '2026-12-22');
        $overtime = $this->overtime($this->budi, '2026-12-22', 60);
        $overtime->assignment()->update(['status' => OvertimeStatus::Approved]);

        $this->assertSame('0.00', $this->slip($this->period(), $this->budi)->overtime_earnings);
    }

    /**
     * @return array<string, array{AdjustmentKind, string, array{string, string, string}}>
     */
    public static function adjustments(): array
    {
        // Without an adjustment: earnings 900.000, cap 270.000, net 630.000.
        return [
            'an addition raises the cap too' => [AdjustmentKind::Addition, '100000', ['1000000.00', '300000.00', '700000.00']],
            'a deduction leaves room for the advance' => [AdjustmentKind::Deduction, '100000', ['900000.00', '270000.00', '530000.00']],
            'all deductions stay under half of the earnings' => [AdjustmentKind::Deduction, '400000', ['900000.00', '50000.00', '450000.00']],
            'an overpayment counts as a deduction' => [AdjustmentKind::Overpayment, '150000', ['900000.00', '270000.00', '480000.00']],
            'a lower deduction this week' => [AdjustmentKind::CashAdvance, '100000', ['900000.00', '100000.00', '800000.00']],
            'no deduction this week' => [AdjustmentKind::CashAdvance, '0', ['900000.00', '0', '900000.00']],
            'a limit above the cap changes nothing' => [AdjustmentKind::CashAdvance, '500000', ['900000.00', '270000.00', '630000.00']],
        ];
    }

    /**
     * @param  array{string, string, string}  $expected
     */
    #[DataProvider('adjustments')]
    public function test_adjustments_and_limits(AdjustmentKind $kind, string $amount, array $expected): void
    {
        $this->attendWeek($this->budi);
        $this->advance($this->budi, '600000');
        $period = $this->period();
        $this->adjust($period, $kind, $amount);

        $totals = $this->totals($this->slip($period, $this->budi));

        $this->assertSame(array_map(floatval(...), $expected), array_map(floatval(...), $totals));
    }

    public function test_a_second_limit_replaces_the_first(): void
    {
        $period = $this->period();
        $this->adjust($period, AdjustmentKind::CashAdvance, '100000');
        $this->adjust($period, AdjustmentKind::CashAdvance, '50000');

        $this->assertSame(['50000.00'], $period->adjustments()->pluck('amount')->all());
    }

    public function test_too_many_deductions_block_the_period(): void
    {
        $this->attendWeek($this->budi);
        $period = $this->period();
        $this->adjust($period, AdjustmentKind::Deduction, '500000');

        $this->assertSame('Potongannya melewati 50% dari pendapatan', $this->sheet($period)->problems[$this->budi->id]);
        $this->expectExceptionMessage('Potongannya melewati 50% dari pendapatan: Budi.');
        $this->submitted($period);
    }

    public function test_the_oldest_cash_advance_is_repaid_first(): void
    {
        $newer = $this->advance($this->budi, '500000', '2026-12-23');
        $older = $this->advance($this->budi, '200000', '2026-12-16');
        $this->attendWeek($this->budi);

        $this->assertSame(
            [[$older->id, '200000.00'], [$newer->id, '70000.00']],
            $this->slip($this->period(), $this->budi)->repayments->map(fn ($repayment): array => [$repayment->cash_advance_id, $repayment->amount])->all(),
        );
    }

    public function test_a_worker_without_a_rate_blocks_the_period(): void
    {
        $dedi = Worker::factory()->onCrewOf($this->project)->create(['name' => 'Dedi']);
        $this->attend($dedi, '2026-12-22');
        $this->attend($dedi, '2026-12-24');
        $this->attend($this->budi, '2026-12-22');
        $period = $this->period();

        $this->assertSame([$dedi->id => 'Tarif harian belum diisi untuk 22 Des dan 24 Des'], $this->sheet($period)->problems);
        $this->expectExceptionMessage('Dedi');
        $this->submitted($period);
    }

    public function test_a_day_that_was_corrected_after_the_approval_is_paid_with_the_next_period(): void
    {
        $this->attend($this->budi, '2026-12-14');
        $this->approved($this->period('2026-12-14'));
        $this->attend($this->budi, '2026-12-15');
        $this->overtime($this->budi, '2026-12-14', 60);
        $this->attend($this->budi, '2026-12-21');

        $this->assertSame(
            [['Kehadiran (periode sebelumnya)', '1'], ['Kehadiran', '1'], ['Lembur jam pertama (periode sebelumnya)', '1']],
            collect($this->lines($this->slip($this->period(), $this->budi)))->map(fn (array $line): array => [$line[0], $line[1]])->all(),
        );
    }

    public function test_weeks_without_payroll_are_offered_but_never_paid_along(): void
    {
        $this->attend($this->budi, '2026-12-08');
        $this->attend($this->budi, '2026-12-21');
        $this->attend($this->mason('Cici'), '2026-12-21');
        $weeks = fn (): array => app(UnpaidWork::class)->weeks($this->project, 0)->map(fn (array $week): array => [$week['from']->toDateString(), $week['workers']])->all();

        $this->assertSame([['2026-12-20', 2], ['2026-12-06', 1]], $weeks());
        $this->assertSame([['Kehadiran', '1', '150000']], $this->lines($this->slip($this->period(), $this->budi)));
        $this->assertSame([['2026-12-06', 1]], $weeks());
    }

    public function test_the_payday_and_the_first_day_of_the_week_come_from_the_settings(): void
    {
        $period = $this->period();
        $this->assertSame(['2026-12-20', '2026-12-26', '2026-12-26'], [$period->starts_on->toDateString(), $period->ends_on->toDateString(), $period->pay_on->toDateString()]);

        // From Monday until Sunday, so the week of 14 December ends on the day before the period above.
        $this->set('workforce.payroll.week_start', 1);
        $this->set('workforce.payroll.payday', 1);
        $before = $this->period('2026-12-15');
        $this->assertSame(['2026-12-14', '2026-12-19', '2026-12-21'], [$before->starts_on->toDateString(), $before->ends_on->toDateString(), $before->pay_on->toDateString()]);
    }

    public function test_the_same_week_cannot_be_opened_twice_and_a_later_week_not_yet(): void
    {
        $period = $this->period();

        try {
            $this->period('2026-12-24');
            $this->fail('The week was opened twice.');
        } catch (BusinessRuleViolation $exception) {
            $this->assertStringContainsString($period->number, $exception->getMessage());
        }

        $this->expectExceptionMessage('Minggu ini belum mulai.');
        app(OpenPayroll::class)->handle($this->clerk, $this->project, Carbon::parse('2026-12-28'));
    }

    public function test_attendance_of_another_project_is_paid_there(): void
    {
        [$other] = $this->team();
        $this->attend($this->budi, '2026-12-21');
        $this->attend($this->budi, '2026-12-22', project: $other);

        $this->assertSame([['Kehadiran', '1', '150000']], $this->lines($this->slip($this->period(), $this->budi)));
        $this->assertSame([['Kehadiran', '1', '150000']], $this->lines($this->slip($this->period(project: $other), $this->budi)));
        $this->assertSame(0, OvertimeAssignment::query()->count());
    }
}
