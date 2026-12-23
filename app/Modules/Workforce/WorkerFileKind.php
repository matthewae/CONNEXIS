<?php

namespace App\Modules\Workforce;

enum WorkerFileKind: string
{
    case IdentityCard = 'identity_card';
    case FamilyCard = 'family_card';
    case Agreement = 'agreement';
    case Certificate = 'certificate';
    case BankBook = 'bank_book';
    case Portrait = 'portrait';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::IdentityCard => 'KTP',
            self::FamilyCard => 'Kartu keluarga',
            self::Agreement => 'Perjanjian kerja',
            self::Certificate => 'Sertifikat kompetensi (SKK)',
            self::BankBook => 'Buku tabungan',
            self::Portrait => 'Pas foto',
            self::Other => 'Berkas lain',
        };
    }
}
