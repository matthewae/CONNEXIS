<?php

namespace App\Modules\Workforce\Models;

use App\Core\Support\IndonesianNumber;
use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\PayslipLineKind;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a payslip. The amount is quantity x rate x multiplier, in whole rupiah.
 *
 * @property int $id
 * @property int $payslip_id
 * @property PayslipLineKind $kind
 * @property ?int $position_id the position on those days, or null for additions and deductions
 * @property string $description
 * @property string $quantity days or hours, see PayslipLineKind
 * @property string $rate for one day or one hour
 * @property string $multiplier
 * @property string $amount always positive, also for deductions
 * @property-read ?Position $position
 */
#[Fillable(['payslip_id', 'kind', 'position_id', 'description', 'quantity', 'rate', 'multiplier', 'amount'])]
class PayslipLine extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PayslipLineKind::class,
            'quantity' => 'decimal:4',
            'rate' => 'decimal:2',
            'multiplier' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * How the amount follows from the rate, for example "2 jam x 1,5 x Rp21.676,30". Empty for amounts
     * that people entered themselves.
     */
    public function calculation(): string
    {
        $quantity = match (true) {
            $this->kind->countsDays() => IndonesianNumber::format($this->quantity, 2).' hari',
            $this->kind->countsHours() => ClockTime::duration(BigDecimal::of($this->quantity)->multipliedBy(60)->toScale(0, RoundingMode::HalfUp)->toInt()),
            default => null,
        };

        return $quantity === null ? '' : implode(' x ', array_filter([
            $quantity,
            BigDecimal::of($this->multiplier)->isEqualTo(1) ? null : IndonesianNumber::format($this->multiplier, 2),
            IndonesianNumber::rupiah($this->rate),
        ]));
    }
}
