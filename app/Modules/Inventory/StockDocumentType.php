<?php

namespace App\Modules\Inventory;

enum StockDocumentType: string
{
    case Opening = 'opening';
    case Issue = 'issue';
    case Return = 'return';
    case Transfer = 'transfer';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Stok awal',
            self::Issue => 'Barang keluar',
            self::Return => 'Barang kembali',
            self::Transfer => 'Pindah gudang',
            self::Adjustment => 'Cocokkan stok',
        };
    }

    /**
     * Document type in the number.
     */
    public function numberCode(): string
    {
        return match ($this) {
            self::Opening => 'SA',
            self::Issue => 'BK',
            self::Return => 'KB',
            self::Transfer => 'PG',
            self::Adjustment => 'PS',
        };
    }

    /**
     * The part of the address of its form. A return is entered on the page of the issue instead.
     */
    public function slug(): string
    {
        return match ($this) {
            self::Opening => 'stok-awal',
            self::Issue => 'keluar',
            self::Return => 'kembali',
            self::Transfer => 'pindah',
            self::Adjustment => 'cocokkan',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $type) {
            if ($type->slug() === $slug) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Whether goods still move after the project has ended. Leftovers must be able to leave.
     */
    public function isAllowedAfterProject(): bool
    {
        return $this !== self::Opening && $this !== self::Issue;
    }
}
