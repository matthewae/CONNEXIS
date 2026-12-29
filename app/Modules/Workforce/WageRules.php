<?php

namespace App\Modules\Workforce;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * How wages are calculated on a date. Every number comes from the settings, except those that a
 * regulation fixes as part of its formula.
 */
final readonly class WageRules
{
    /** Hours in a month of 40 hours a week. PP 35/2021 derives the hourly wage from it. */
    private const MONTHLY_HOURS = 173;

    /**
     * Work on a rest day or a public holiday, as multiples of the hourly wage: the normal hours of a
     * day, the first hour after them, and all later hours. PP 35/2021 article 31.
     */
    private const HOLIDAY_MULTIPLES = ['2', '3', '4'];

    /**
     * @param  int  $workDays  working days in a week, 5 or 6
     * @param  string  $firstHour  percentage of the hourly wage for the first hour of overtime
     * @param  string  $laterHours  percentage for the hours after that
     * @param  string  $fixedRate  amount for one hour when overtime has a fixed rate
     * @param  bool  $paysHolidayRates  false when a rest day or holiday is paid like any other day
     * @param  string  $cashAdvanceCap  largest percentage of the earnings that repays cash advances
     * @param  string  $deductionLimit  largest percentage of the earnings that all deductions may take
     */
    public function __construct(
        public int $workDays = 6,
        public OvertimePay $overtimePay = OvertimePay::Multiplied,
        public string $firstHour = '150',
        public string $laterHours = '200',
        public string $fixedRate = '0',
        public bool $paysHolidayRates = true,
        public PaidLeave $paidLeave = PaidLeave::None,
        public string $cashAdvanceCap = '30',
        public string $deductionLimit = '50',
    ) {}

    public static function on(Settings $settings, Project $project, Carbon $date): self
    {
        $value = fn (string $key): mixed => $settings->get($key, $project, $date);

        return new self(
            workDays: (int) $value('workforce.payroll.work_days'),
            overtimePay: OvertimePay::from($value('workforce.overtime.pay')),
            firstHour: (string) $value('workforce.overtime.first_hour'),
            laterHours: (string) $value('workforce.overtime.later_hours'),
            fixedRate: (string) $value('workforce.overtime.fixed_rate'),
            paysHolidayRates: $value('workforce.payroll.holiday_work') === 'overtime',
            paidLeave: PaidLeave::from($value('workforce.payroll.paid_leave')),
            cashAdvanceCap: (string) $value('workforce.cash_advance.deduction_cap'),
            deductionLimit: (string) $value('workforce.payroll.deduction_limit'),
        );
    }

    /**
     * Normal hours in a day: 7 in a week of six days, and 8 in a week of five.
     */
    public function normalHours(): int
    {
        return $this->workDays === 5 ? 8 : 7;
    }

    /**
     * Sunday, and also Saturday in a week of five days.
     */
    public function isRestDay(Carbon $date): bool
    {
        return $date->dayOfWeekIso > $this->workDays;
    }

    /**
     * Whether a recorded day earns anything. Nobody misses work on a day on which nobody works, so leave
     * on such a day is not paid.
     */
    public function paysFor(AttendanceStatus $status, bool $isDayOff): bool
    {
        return $status->isAtWork() || (! $isDayOff && in_array($status, $this->paidLeave->statuses(), true));
    }

    /**
     * The hourly wage of someone who is paid by the day: the daily rate times the working days of a
     * month, divided by its hours.
     */
    public function hourlyRate(string $dailyRate): string
    {
        return (string) BigDecimal::of($dailyRate)
            ->multipliedBy($this->workDays === 5 ? 21 : 25)
            ->dividedBy(self::MONTHLY_HOURS, 2, RoundingMode::HalfUp);
    }

    /**
     * A day of work on a rest day or a holiday.
     */
    public function holidayWork(string $dailyRate, string $dayFraction): WagePart
    {
        return new WagePart(
            'Kerja di hari libur',
            BigDecimal::of($dayFraction)->multipliedBy($this->normalHours() * 60)->toScale(0, RoundingMode::HalfUp)->toInt(),
            $this->hourlyRate($dailyRate),
            self::HOLIDAY_MULTIPLES[0],
        );
    }

    /**
     * Overtime of one day, split where the rate changes.
     *
     * @return list<WagePart>
     */
    public function overtime(string $dailyRate, int $minutes, bool $isHoliday): array
    {
        if ($this->overtimePay === OvertimePay::Fixed) {
            return [new WagePart('Lembur', $minutes, $this->fixedRate)];
        }

        $rate = $this->hourlyRate($dailyRate);
        [$first, $later] = $isHoliday && $this->paysHolidayRates
            ? [new WagePart('Lembur hari libur, jam pertama', min(60, $minutes), $rate, self::HOLIDAY_MULTIPLES[1]), new WagePart('Lembur hari libur, jam berikutnya', $minutes - 60, $rate, self::HOLIDAY_MULTIPLES[2])]
            : [new WagePart('Lembur jam pertama', min(60, $minutes), $rate, $this->multiple($this->firstHour)), new WagePart('Lembur jam berikutnya', $minutes - 60, $rate, $this->multiple($this->laterHours))];

        return array_values(array_filter([$first, $later], fn (WagePart $part): bool => $part->minutes > 0));
    }

    /**
     * The most that may be deducted for cash advances, in whole rupiah. Other deductions come first,
     * because all of them together have a limit too.
     */
    public function cashAdvanceLimit(BigDecimal $earnings, BigDecimal $otherDeductions): BigDecimal
    {
        $room = $this->part($earnings, $this->deductionLimit)->minus($otherDeductions);

        return BigDecimal::max(BigDecimal::zero(), BigDecimal::min($room, $this->part($earnings, $this->cashAdvanceCap)));
    }

    public function allowsDeductions(BigDecimal $earnings, BigDecimal $deductions): bool
    {
        return $deductions->isLessThanOrEqualTo($this->part($earnings, $this->deductionLimit));
    }

    /**
     * Rounded down, so that a limit is never passed.
     */
    private function part(BigDecimal $amount, string $percentage): BigDecimal
    {
        return $amount->multipliedBy($percentage)->dividedBy(100, 0, RoundingMode::Down);
    }

    private function multiple(string $percentage): string
    {
        return (string) BigDecimal::of($percentage)->dividedBy(100, 2, RoundingMode::HalfUp);
    }
}
