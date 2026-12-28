<?php

namespace App\Core\Access;

final class TemporaryPassword
{
    /**
     * Letters and numbers that cannot be mistaken for each other when read aloud or copied from paper.
     */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Twelve random characters now and then hold no digit, and the password rules refuse those.
     */
    public static function generate(): string
    {
        do {
            $password = self::random();
        } while (preg_match('/[a-z]/', $password) !== 1 || preg_match('/\d/', $password) !== 1);

        return $password;
    }

    private static function random(): string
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
