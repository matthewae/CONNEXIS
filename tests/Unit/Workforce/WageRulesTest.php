<?php

namespace Tests\Unit\Workforce;

use App\Modules\Workforce\OvertimePay;
use App\Modules\Workforce\PayslipLineKind;
use App\Modules\Workforce\PayslipLineSet;
use App\Modules\Workforce\WagePart;
use App\Modules\Workforce\WageRules;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WageRulesTest extends TestCase
{
    /**
     * @param  list<WagePart>  $parts
     * @return list<array{int, string}>
     */
    private function tiers(array $parts): array
    {
        return array_map(fn (WagePart $part): array => [$part->minutes, $part->multiplier], $parts);
    }

    #[DataProvider('hourlyRates')]
    public function test_the_hourly_wage_follows_the_working_days_of_a_week(int $workDays, string $dailyRate, string $expected): void
    {
        $this->assertSame($expected, (new WageRules(workDays: $workDays))->hourlyRate($dailyRate));
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function hourlyRates(): array
    {
        return [
            'six days: 150.000 x 25 / 173' => [6, '150000.00', '21676.30'],
            'five days: 150.000 x 21 / 173' => [5, '150000.00', '18208.09'],
        ];
    }

    /**
     * @param  list<array{int, string}>  $expected
     */
    #[DataProvider('overtimes')]
    public function test_overtime_is_split_where_the_rate_changes(int $minutes, bool $isHoliday, array $expected): void
    {
        $this->assertSame($expected, $this->tiers((new WageRules)->overtime('150000.00', $minutes, $isHoliday)));
    }

    /**
     * @return array<string, array{int, bool, list<array{int, string}>}>
     */
    public static function overtimes(): array
    {
        return [
            'half an hour' => [30, false, [[30, '1.50']]],
            'exactly one hour' => [60, false, [[60, '1.50']]],
            'two and a half hours' => [150, false, [[60, '1.50'], [90, '2.00']]],
            'one hour on a holiday' => [60, true, [[60, '3']]],
            'three hours on a holiday' => [180, true, [[60, '3'], [120, '4']]],
        ];
    }

    public function test_a_day_of_work_on_a_holiday_pays_the_normal_hours_twice(): void
    {
        $six = (new WageRules)->holidayWork('150000.00', '1.00');
        $five = (new WageRules(workDays: 5))->holidayWork('150000.00', '0.50');

        $this->assertSame([[420, '2'], [240, '2']], $this->tiers([$six, $five]));
    }

    public function test_a_company_can_pay_holidays_like_other_days_or_pay_overtime_by_a_fixed_rate(): void
    {
        $regular = new WageRules(paysHolidayRates: false, firstHour: '125.5');
        $fixed = (new WageRules(overtimePay: OvertimePay::Fixed, fixedRate: '20000'))->overtime('150000.00', 90, true);

        $this->assertSame([[60, '1.26'], [30, '2.00']], $this->tiers($regular->overtime('150000.00', 90, true)));
        $this->assertSame([90, '20000', '1'], [$fixed[0]->minutes, $fixed[0]->hourlyRate, $fixed[0]->multiplier]);
    }

    public function test_rest_days_follow_the_working_days(): void
    {
        [$saturday, $sunday] = [Carbon::parse('2026-12-26'), Carbon::parse('2026-12-27')];

        $this->assertSame([false, true], array_map((new WageRules)->isRestDay(...), [$saturday, $sunday]));
        $this->assertSame([true, true], array_map((new WageRules(workDays: 5))->isRestDay(...), [$saturday, $sunday]));
    }

    #[DataProvider('limits')]
    public function test_a_cash_advance_takes_no_more_than_both_limits_allow(string $earnings, string $otherDeductions, string $expected): void
    {
        $this->assertSame($expected, (string) (new WageRules)->cashAdvanceLimit(BigDecimal::of($earnings), BigDecimal::of($otherDeductions)));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function limits(): array
    {
        return [
            '30% rounded down' => ['965029', '0', '289508'],
            'less when other deductions take a part of the 50%' => ['1000000', '350000', '150000'],
            'nothing when they take all of it' => ['1000000', '600000', '0'],
        ];
    }

    /**
     * The example in docs/04-alur-kerja.md: six days and twice one hour of overtime.
     */
    public function test_days_and_hours_with_the_same_rate_become_one_line_that_can_be_checked_by_hand(): void
    {
        $rules = new WageRules;
        $set = new PayslipLineSet;

        foreach (range(1, 2) as $day) {
            foreach ($rules->overtime('150000.00', 60, false) as $part) {
                $set->addHours(PayslipLineKind::Overtime, $part, 7);
            }
        }

        foreach (range(1, 6) as $day) {
            $set->add(PayslipLineKind::Attendance, 'Kehadiran', '1.00', '150000.00', positionId: 7);
        }

        // Two bonuses with the same note are still two bonuses.
        $set->add(PayslipLineKind::Addition, 'Uang makan', '1', '10000.00');
        $set->add(PayslipLineKind::Addition, 'Uang makan', '1', '10000.00');

        $this->assertSame([
            ['Kehadiran', '6.0000', '900000.00'],
            ['Lembur jam pertama', '2.0000', '65029.00'],
            ['Uang makan', '1.0000', '10000.00'],
            ['Uang makan', '1.0000', '10000.00'],
        ], $set->lines()->map(fn ($line): array => [$line->description, $line->quantity, $line->amount])->all());
        $this->assertSame('6 hari x Rp150.000', $set->lines()[0]->calculation());
        $this->assertSame('2 jam x 1,5 x Rp21.676,30', $set->lines()[1]->calculation());
        $this->assertSame('', $set->lines()[2]->calculation());
    }
}
