<?php

namespace App\Modules\Workforce\Models;

use App\Modules\Workforce\AdjustmentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that people add to the calculation of one worker in one period.
 *
 * @property int $id
 * @property int $payroll_period_id
 * @property int $worker_id
 * @property AdjustmentKind $kind
 * @property string $amount always positive. For a cash advance it is the most that may be deducted.
 * @property string $note
 * @property int $created_by
 * @property-read PayrollPeriod $period
 * @property-read Worker $worker
 */
#[Fillable(['payroll_period_id', 'worker_id', 'kind', 'amount', 'note', 'created_by'])]
class PayrollAdjustment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AdjustmentKind::class,
            'amount' => 'decimal:2',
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
}
