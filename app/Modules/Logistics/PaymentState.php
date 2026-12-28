<?php

namespace App\Modules\Logistics;

/**
 * How far an order is paid, compared with what it costs.
 */
enum PaymentState
{
    case Unpaid;
    case Partial;
    case Settled;
    case Overpaid;

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Belum dibayar',
            self::Partial => 'Dibayar sebagian',
            self::Settled => 'Lunas',
            self::Overpaid => 'Lebih bayar',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unpaid => 'flat',
            self::Partial => 'wait',
            self::Settled => 'good',
            self::Overpaid => 'bad',
        };
    }
}
