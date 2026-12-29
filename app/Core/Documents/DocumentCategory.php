<?php

namespace App\Core\Documents;

enum DocumentCategory: string
{
    case Contract = 'contract';
    case Budget = 'budget';
    case Drawing = 'drawing';
    case Letter = 'letter';
    case Minutes = 'minutes';
    case Report = 'report';
    case Photo = 'photo';
    case Receipt = 'receipt';
    case Identity = 'identity';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Kontrak dan adendum',
            self::Budget => 'RAB',
            self::Drawing => 'Gambar kerja',
            self::Letter => 'Surat',
            self::Minutes => 'Berita acara',
            self::Report => 'Laporan',
            self::Photo => 'Foto lapangan',
            self::Receipt => 'Bon atau faktur',
            self::Identity => 'KTP dan data pekerja',
            self::Other => 'Lainnya',
        };
    }

    /**
     * Suggested protection. The uploader may choose another one, except for personal data.
     */
    public function defaultConfidentiality(): DocumentConfidentiality
    {
        return match ($this) {
            self::Contract, self::Budget => DocumentConfidentiality::ClientPrices,
            self::Receipt => DocumentConfidentiality::InternalPrices,
            self::Identity => DocumentConfidentiality::PersonalData,
            default => DocumentConfidentiality::ProjectTeam,
        };
    }

    public function allows(DocumentConfidentiality $confidentiality): bool
    {
        return $this !== self::Identity || $confidentiality === DocumentConfidentiality::PersonalData;
    }
}
