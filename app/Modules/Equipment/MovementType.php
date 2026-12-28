<?php

namespace App\Modules\Equipment;

use App\Modules\Equipment\Models\EquipmentUnit;

/**
 * Everything that can happen to a unit. The status of a unit changes only through one of these.
 */
enum MovementType: string
{
    case Register = 'register';
    case Transfer = 'transfer';
    case Issue = 'issue';
    case Return = 'return';
    case Repair = 'repair';
    case Repaired = 'repaired';
    case Lost = 'lost';
    case Found = 'found';
    case ReturnToVendor = 'return_to_vendor';
    case Dispose = 'dispose';

    /**
     * What happened, for the history.
     */
    public function label(): string
    {
        return match ($this) {
            self::Register => 'Alat masuk',
            self::Transfer => 'Pindah lokasi',
            self::Issue => 'Diserahkan ke pemakai',
            self::Return => 'Kembali dari pemakai',
            self::Repair => 'Masuk perbaikan',
            self::Repaired => 'Selesai diperbaiki',
            self::Lost => 'Dilaporkan hilang',
            self::Found => 'Ditemukan kembali',
            self::ReturnToVendor => 'Kembali ke vendor',
            self::Dispose => 'Dihapus dari daftar',
        };
    }

    /**
     * What someone wants to do, for a button and the title of the form.
     */
    public function action(): string
    {
        return match ($this) {
            self::Register => 'Catat alat masuk',
            self::Transfer => 'Pindahkan alat',
            self::Issue => 'Serahkan ke pemakai',
            self::Return => 'Terima dari pemakai',
            self::Repair => 'Kirim ke perbaikan',
            self::Repaired => 'Selesai diperbaiki',
            self::Lost => 'Laporkan hilang',
            self::Found => 'Catat ditemukan',
            self::ReturnToVendor => 'Kembalikan ke vendor',
            self::Dispose => 'Hapus dari daftar',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Register => 'Alat yang baru datang.',
            self::Transfer => 'Ke proyek lain, atau kembali ke gudang perusahaan.',
            self::Issue => 'Dipinjam mandor atau pekerja di proyek ini.',
            self::Return => 'Pemakai mengembalikan alat ke petugas.',
            self::Repair => 'Alat tidak bisa dipakai sampai selesai diperbaiki.',
            self::Repaired => 'Alat bisa dipakai lagi.',
            self::Lost => 'Alat tidak ditemukan.',
            self::Found => 'Alat yang hilang sudah ditemukan.',
            self::ReturnToVendor => 'Untuk alat sewa. Biaya sewanya berhenti pada tanggal ini.',
            self::Dispose => 'Dijual, rusak total, atau tidak akan ditemukan lagi.',
        };
    }

    /**
     * The name in an address.
     */
    public function slug(): string
    {
        return match ($this) {
            self::Register => 'masuk',
            self::Transfer => 'pindah',
            self::Issue => 'serahkan',
            self::Return => 'terima-kembali',
            self::Repair => 'perbaikan',
            self::Repaired => 'selesai-diperbaiki',
            self::Lost => 'hilang',
            self::Found => 'ditemukan',
            self::ReturnToVendor => 'kembalikan-ke-vendor',
            self::Dispose => 'hapus',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        return collect(self::recordable())->first(fn (self $type): bool => $type->slug() === $slug);
    }

    /**
     * Statuses in which a unit must be for this to be possible.
     *
     * @return list<UnitStatus>
     */
    public function startsFrom(): array
    {
        return match ($this) {
            self::Register => [],
            self::Transfer, self::Issue => [UnitStatus::Available],
            self::Return => [UnitStatus::InUse],
            self::Repair => [UnitStatus::Available, UnitStatus::InUse],
            self::Repaired => [UnitStatus::InRepair],
            self::Lost => [UnitStatus::Available, UnitStatus::InUse, UnitStatus::InRepair],
            self::Found => [UnitStatus::Lost],
            self::ReturnToVendor => [UnitStatus::Available, UnitStatus::InRepair],
            self::Dispose => [UnitStatus::Available, UnitStatus::InRepair, UnitStatus::Lost],
        };
    }

    public function endsAs(): UnitStatus
    {
        return match ($this) {
            self::Register, self::Transfer, self::Return, self::Repaired, self::Found => UnitStatus::Available,
            self::Issue => UnitStatus::InUse,
            self::Repair => UnitStatus::InRepair,
            self::Lost => UnitStatus::Lost,
            self::ReturnToVendor => UnitStatus::Returned,
            self::Dispose => UnitStatus::Disposed,
        };
    }

    /**
     * Rented units belong to a vendor and a project. They leave the list by going back, or when they stay lost.
     */
    public function allowsOwnershipOf(EquipmentUnit $unit): bool
    {
        $isRented = $unit->ownership === Ownership::Rented;

        return match ($this) {
            self::Transfer => ! $isRented,
            self::ReturnToVendor => $isRented,
            self::Dispose => ! $isRented || $unit->status === UnitStatus::Lost,
            default => true,
        };
    }

    /**
     * Whether someone checks the unit at that moment. Otherwise it keeps the condition it had.
     */
    public function asksCondition(): bool
    {
        return ! in_array($this, [self::Lost, self::Dispose], true);
    }

    public function needsReason(): bool
    {
        return in_array($this, [self::Repair, self::Lost, self::Dispose], true);
    }

    /**
     * Whether the unit stays in the project afterwards and may be used there.
     */
    public function keepsUnitOnSite(): bool
    {
        return ! in_array($this, [self::Lost, self::ReturnToVendor, self::Dispose], true);
    }

    /**
     * Whether goods change hands, so that both sides sign.
     */
    public function isHandover(): bool
    {
        return in_array($this, [self::Transfer, self::Issue, self::Return, self::Repair, self::Repaired, self::ReturnToVendor], true);
    }

    public function numberCode(): string
    {
        return in_array($this, [self::Lost, self::Found, self::Dispose], true) ? 'BA-ALAT' : 'BAST-ALAT';
    }

    public function permission(): string
    {
        return $this === self::Dispose ? EquipmentAccess::APPROVE : EquipmentAccess::MANAGE;
    }

    /**
     * Whether this can happen to the unit as it is now.
     */
    public function suits(EquipmentUnit $unit): bool
    {
        return in_array($unit->status, $this->startsFrom(), true)
            && $this->allowsOwnershipOf($unit)
            && ($this !== self::Issue || $unit->condition !== UnitCondition::HeavyDamage);
    }

    /**
     * What a person can record. Units arrive through their own forms.
     *
     * @return list<self>
     */
    public static function recordable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type !== self::Register));
    }
}
