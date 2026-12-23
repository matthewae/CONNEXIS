<?php

namespace App\Core\Projects;

enum ClientType: string
{
    case Government = 'government';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Government => 'Pemerintah',
            self::Private => 'Swasta',
        };
    }
}
