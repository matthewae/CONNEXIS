<?php

namespace App\Modules\Workforce\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A part of a cash advance that came back, by a deduction on a payslip or in cash. Once the payslip is
 * approved the row stays, and a mistake is cancelled instead of removed.
 *
 * @property int $id
 * @property int $cash_advance_id
 * @property ?int $payslip_id null when it was repaid in cash
 * @property string $amount
 * @property Carbon $repaid_on
 * @property ?string $note
 * @property ?Carbon $cancelled_at
 * @property int $created_by
 * @property-read CashAdvance $cashAdvance
 * @property-read ?Payslip $payslip
 */
#[Fillable(['cash_advance_id', 'payslip_id', 'amount', 'repaid_on', 'note', 'cancelled_at', 'created_by'])]
class CashAdvanceRepayment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'repaid_on' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CashAdvance, $this>
     */
    public function cashAdvance(): BelongsTo
    {
        return $this->belongsTo(CashAdvance::class);
    }

    /**
     * @return BelongsTo<Payslip, $this>
     */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
