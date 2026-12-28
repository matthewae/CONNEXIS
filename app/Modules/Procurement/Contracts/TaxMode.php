<?php

namespace App\Modules\Procurement\Contracts;

/**
 * How value added tax (PPN) relates to the prices of the vendor.
 */
enum TaxMode: string
{
    case None = 'none';
    case Exclusive = 'exclusive';
    case Inclusive = 'inclusive';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Tanpa PPN',
            self::Exclusive => 'PPN ditambahkan ke harga',
            self::Inclusive => 'Harga sudah termasuk PPN',
        };
    }
}
