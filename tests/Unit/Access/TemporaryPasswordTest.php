<?php

namespace Tests\Unit\Access;

use App\Core\Access\TemporaryPassword;
use PHPUnit\Framework\TestCase;

class TemporaryPasswordTest extends TestCase
{
    /**
     * Without the check about 1 in 38 had no digit, so 1.000 of them are certain to show it.
     */
    public function test_every_password_has_letters_and_digits(): void
    {
        $passwords = array_map(fn (): string => TemporaryPassword::generate(), range(1, 1000));

        $this->assertSame($passwords, preg_grep('/^(?=.*[a-z])(?=.*\d)[a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4}$/', $passwords));
    }
}
