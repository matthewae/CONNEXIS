<?php

namespace App\Core\Documents;

/**
 * Who may open a document, besides having access to the documents of the project.
 */
enum DocumentConfidentiality: string
{
    case ProjectTeam = 'project_team';
    case InternalPrices = 'internal_prices';
    case ClientPrices = 'client_prices';
    case PersonalData = 'personal_data';

    public function label(): string
    {
        return match ($this) {
            self::ProjectTeam => 'Semua anggota proyek',
            self::InternalPrices => 'Yang boleh melihat harga internal',
            self::ClientPrices => 'Yang boleh melihat harga klien',
            self::PersonalData => 'Yang boleh melihat data pribadi',
        };
    }

    public function permission(): ?string
    {
        return match ($this) {
            self::ProjectTeam => null,
            self::InternalPrices => 'internal-prices.view',
            self::ClientPrices => 'client-prices.view',
            self::PersonalData => 'personal-data.view',
        };
    }
}
