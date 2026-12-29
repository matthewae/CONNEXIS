<?php

namespace App\Core\Catalog;

enum ItemTracking: string
{
    case Quantity = 'quantity';
    case Unit = 'unit';

    public function label(): string
    {
        return match ($this) {
            self::Quantity => 'Dihitung jumlahnya',
            self::Unit => 'Dicatat satu per satu',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Quantity => 'Untuk semen, besi, paku, atau alat kecil. Yang dicatat hanya berapa banyak.',
            self::Unit => 'Untuk mesin dan alat bernomor seri. Setiap unit punya kondisi dan riwayat sendiri.',
        };
    }
}
