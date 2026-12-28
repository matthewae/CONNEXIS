<?php

namespace App\Modules\Logistics\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportPayment;
use App\Modules\Logistics\PaymentMethod;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The money of an order: paying in parts, getting back what was too much, and taking back mistakes. What
 * is still to be paid changes only while the order is locked, so two people cannot pay the same part.
 */
final class SettleOrder
{
    public function __construct(private readonly LogisticsAccess $access) {}

    /**
     * An advance is allowed as soon as the order is approved, up to the approved amount.
     */
    public function pay(User $actor, TransportOrder $order, string $amount, Carbon $on, PaymentMethod $method, ?string $notes): TransportPayment
    {
        return DB::transaction(function () use ($actor, $order, $amount, $on, $method, $notes): TransportPayment {
            $order = $this->lock($actor, $order, $on);
            $unpaid = $order->unpaid();

            if ($unpaid->isLessThan($amount)) {
                throw new BusinessRuleViolation($unpaid->isPositive()
                    ? 'Yang belum dibayar tinggal '.IndonesianNumber::rupiah($unpaid).'.'
                    : 'Order ini sudah dibayar penuh.');
            }

            return $this->store($actor, $order, $amount, $on, $method, $notes, 'paid');
        }, attempts: 3);
    }

    /**
     * The carrier gives money back: an advance for a transport that does not happen, or what was too much.
     */
    public function refund(User $actor, TransportOrder $order, string $amount, Carbon $on, PaymentMethod $method, ?string $notes): TransportPayment
    {
        return DB::transaction(function () use ($actor, $order, $amount, $on, $method, $notes): TransportPayment {
            $order = $this->lock($actor, $order, $on);
            $refundable = $order->refundable();

            if ($refundable->isLessThan($amount)) {
                throw new BusinessRuleViolation($refundable->isPositive()
                    ? 'Yang bisa dikembalikan paling banyak '.IndonesianNumber::rupiah($refundable).'.'
                    : 'Tidak ada uang yang harus dikembalikan untuk order ini.');
            }

            return $this->store($actor, $order, (string) BigDecimal::of($amount)->negated(), $on, $method, $notes, 'refunded');
        }, attempts: 3);
    }

    /**
     * Money that was handed over disappears from the books here, so that needs someone who approves.
     */
    public function cancel(User $actor, TransportPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($actor, $payment, $reason): void {
            $order = TransportOrder::query()->with('project')->lockForUpdate()->findOrFail($payment->transport_order_id);
            $this->access->ensure($actor, LogisticsAccess::APPROVE, $order->project);
            $this->access->ensure($actor, LogisticsAccess::SEE_RATES, $order->project);
            $payment = $order->payments()->whereNull('cancelled_at')->lockForUpdate()->find($payment->id)
                ?? throw new BusinessRuleViolation('Catatan ini sudah dibatalkan. Muat ulang halaman.');

            if ($order->paid()->isLessThan($payment->amount)) {
                throw new BusinessRuleViolation('Uangnya sudah tercatat dikembalikan. Batalkan catatan pengembaliannya dulu.');
            }

            $payment->update(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
            $order->recordAudit('payment_cancelled', ['amount' => $payment->amount, 'paid_on' => $payment->paid_on->toDateString()], note: $reason);
        }, attempts: 3);
    }

    private function lock(User $actor, TransportOrder $order, Carbon $on): TransportOrder
    {
        $order = TransportOrder::query()->with('project')->lockForUpdate()->findOrFail($order->id);

        if (! $this->access->canPay($actor, $order->project)) {
            throw new AuthorizationException;
        }

        if (! $order->status->isIssued()) {
            throw new BusinessRuleViolation('Pembayaran baru bisa dicatat setelah ordernya disetujui.');
        }

        if ($on->isAfter(today())) {
            throw new BusinessRuleViolation('Tanggal ini belum lewat.');
        }

        return $order;
    }

    private function store(User $actor, TransportOrder $order, string $amount, Carbon $on, PaymentMethod $method, ?string $notes, string $action): TransportPayment
    {
        $payment = $order->payments()->create(['paid_on' => $on, 'amount' => $amount, 'method' => $method, 'notes' => $notes, 'created_by' => $actor->id]);
        $order->recordAudit($action, after: ['amount' => (string) BigDecimal::of($amount)->abs()->toScale(2), 'paid_on' => $on->toDateString(), 'payment_method' => $method->label()], note: $notes);

        return $payment;
    }
}
