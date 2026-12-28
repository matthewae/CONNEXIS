<?php

namespace App\Modules\Workforce;

/**
 * What people may change in a calculated payslip. Everything else follows from the attendance.
 */
enum AdjustmentKind: string
{
    case Addition = 'addition';
    case Overpayment = 'overpayment';
    case Deduction = 'deduction';
    case CashAdvance = 'cash_advance';

    public function label(): string
    {
        return match ($this) {
            self::Addition => 'Tambahan',
            self::Overpayment => 'Kelebihan bayar sebelumnya',
            self::Deduction => 'Potongan lain',
            self::CashAdvance => 'Batas potongan kasbon',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Addition => 'Uang makan, bonus, atau kekurangan bayar minggu lalu. Ikut menjadi biaya proyek.',
            self::Overpayment => 'Upah minggu lalu terlalu besar dan ditarik kembali. Mengurangi biaya proyek.',
            self::Deduction => 'Iuran, pajak, atau denda sesuai perjanjian. Biaya proyek tidak berkurang.',
            self::CashAdvance => 'Potongan kasbon minggu ini tidak melewati angka ini. Isi 0 untuk menunda.',
        };
    }

    /**
     * The line that it becomes on the payslip. A cash advance limit has none.
     */
    public function lineKind(): ?PayslipLineKind
    {
        return match ($this) {
            self::Addition => PayslipLineKind::Addition,
            self::Overpayment => PayslipLineKind::Overpayment,
            self::Deduction => PayslipLineKind::Deduction,
            self::CashAdvance => null,
        };
    }
}
