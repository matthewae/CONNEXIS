<?php

namespace App\Core\Projects;

enum ContractContext: string
{
    case Private = 'private';
    case GovernmentContract = 'government_contract';
    case GovernmentSelfManaged = 'government_swakelola';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Kontrak swasta',
            self::GovernmentContract => 'Kontrak pemerintah',
            self::GovernmentSelfManaged => 'Swakelola pemerintah',
        };
    }
}
