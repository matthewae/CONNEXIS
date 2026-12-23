<?php

namespace App\Modules\Inventory\Contracts;

enum MovementType: string
{
    case Receipt = 'receipt';
    case Opening = 'opening';
    case Issue = 'issue';
    case Return = 'return';
    case Adjustment = 'adjustment';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Penerimaan',
            self::Opening => 'Stok awal',
            self::Issue => 'Barang keluar',
            self::Return => 'Barang kembali',
            self::Adjustment => 'Cocokkan stok',
            self::TransferIn => 'Pindah masuk',
            self::TransferOut => 'Pindah keluar',
            self::Reversal => 'Pembatalan',
        };
    }
}
