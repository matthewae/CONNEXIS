<?php

namespace App\Core\Catalog;

enum VendorType: string
{
    case Supplier = 'supplier';
    case EquipmentRental = 'equipment_rental';
    case Transport = 'transport';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Supplier => 'Toko atau pemasok material',
            self::EquipmentRental => 'Penyewaan alat',
            self::Transport => 'Jasa angkutan',
            self::Other => 'Lainnya',
        };
    }
}
