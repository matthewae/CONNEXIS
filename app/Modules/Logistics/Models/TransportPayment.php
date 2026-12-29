<?php

namespace App\Modules\Logistics\Models;

use App\Models\User;
use App\Modules\Logistics\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money that went to the carrier. It is negative when money came back, and stays readable when cancelled.
 *
 * @property int $id
 * @property int $transport_order_id
 * @property Carbon $paid_on
 * @property string $amount
 * @property PaymentMethod $method
 * @property ?string $notes
 * @property ?Carbon $cancelled_at
 * @property ?int $cancelled_by
 * @property ?string $cancel_reason
 * @property int $created_by
 * @property-read TransportOrder $order
 * @property-read User $author
 */
#[Fillable(['paid_on', 'amount', 'method', 'notes', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by'])]
class TransportPayment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TransportOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(TransportOrder::class, 'transport_order_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isRefund(): bool
    {
        return (float) $this->amount < 0;
    }
}
