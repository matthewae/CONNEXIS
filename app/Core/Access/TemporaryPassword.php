<?php

namespace App\Core\Access;

final class TemporaryPassword
{
    /**
     * Letters and numbers that cannot be mistaken for each other when read aloud or copied from paper.
     */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function generate(): string
    {
        $groups = [];

        for ($group = 0; $group < 3; $group++) {
            $characters = '';

            for ($position = 0; $position < 4; $position++) {
                $characters .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            $groups[] = $characters;
        }

        return implode('-', $groups);
    }
}
