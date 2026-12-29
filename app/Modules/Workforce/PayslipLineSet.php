<?php

namespace App\Modules\Workforce;

use App\Modules\Workforce\Models\PayslipLine;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;

/**
 * Adds up the days and hours of a payslip that have the same rate, so that the payslip can be checked
 * with a calculator. Rounding happens once per line, to whole rupiah.
 */
final class PayslipLineSet
{
    /** @var array<string, array{kind: PayslipLineKind, position: ?int, description: string, quantity: BigRational, rate: string, multiplier: string}> */
    private array $rows = [];

    public function add(PayslipLineKind $kind, string $description, BigRational|string $quantity, string $rate, string $multiplier = '1', ?int $positionId = null): void
    {
        $key = implode('|', [$kind->position(), $description, $multiplier, $rate, $positionId, $positionId === null ? count($this->rows) : '']);
        $row = $this->rows[$key] ?? ['kind' => $kind, 'position' => $positionId, 'description' => $description, 'quantity' => BigRational::zero(), 'rate' => $rate, 'multiplier' => $multiplier];
        $row['quantity'] = $row['quantity']->plus($quantity);
        $this->rows[$key] = $row;
    }

    public function addHours(PayslipLineKind $kind, WagePart $part, ?int $positionId, string $suffix = ''): void
    {
        $this->add($kind, $part->description.$suffix, BigRational::ofFraction($part->minutes, 60), $part->hourlyRate, $part->multiplier, $positionId);
    }

    /**
     * One recorded day that WageRules::paysFor() pays.
     */
    public function addDay(WageRules $rules, AttendanceStatus $status, string $dayFraction, string $dailyRate, bool $isDayOff, ?int $positionId, string $suffix = ''): void
    {
        if (! $status->isAtWork()) {
            $this->add(PayslipLineKind::Leave, $status->label().' tetap dibayar', '1', $dailyRate, positionId: $positionId);
        } elseif ($rules->paysHolidayRates && $isDayOff) {
            $this->addHours(PayslipLineKind::Holiday, $rules->holidayWork($dailyRate, $dayFraction), $positionId, $suffix);
        } else {
            $this->add(PayslipLineKind::Attendance, "Kehadiran{$suffix}", $dayFraction, $dailyRate, positionId: $positionId);
        }
    }

    /**
     * The overtime of one day.
     */
    public function addOvertime(WageRules $rules, int $minutes, string $dailyRate, bool $isDayOff, ?int $positionId, string $suffix = ''): void
    {
        foreach ($rules->overtime($dailyRate, $minutes, $isDayOff) as $part) {
            $this->addHours(PayslipLineKind::Overtime, $part, $positionId, $suffix);
        }
    }

    /**
     * What all of it is worth before a line is rounded to whole rupiah.
     */
    public function value(): BigDecimal
    {
        return array_reduce($this->rows, fn (BigRational $sum, array $row): BigRational => $sum->plus($this->valueOf($row)), BigRational::zero())
            ->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * By kind, and within a kind in the order in which the work was added. So the first hour of
     * overtime comes before the later hours, and an old rate before the new one.
     *
     * @return Collection<int, PayslipLine> not stored yet
     */
    public function lines(): Collection
    {
        $rows = $this->rows;
        uasort($rows, fn (array $a, array $b): int => $a['kind']->position() <=> $b['kind']->position());

        return new Collection(array_values(array_map(fn (array $row): PayslipLine => new PayslipLine([
            'kind' => $row['kind'],
            'position_id' => $row['position'],
            'description' => $row['description'],
            'quantity' => (string) $row['quantity']->toScale(4, RoundingMode::HalfUp),
            'rate' => $row['rate'],
            'multiplier' => $row['multiplier'],
            'amount' => (string) $this->valueOf($row)->toScale(0, RoundingMode::HalfUp),
        ]), $rows)));
    }

    /**
     * @param  array{quantity: BigRational, rate: string, multiplier: string, ...}  $row
     */
    private function valueOf(array $row): BigRational
    {
        return $row['quantity']->multipliedBy(BigDecimal::of($row['rate']))->multipliedBy(BigDecimal::of($row['multiplier']));
    }
}
