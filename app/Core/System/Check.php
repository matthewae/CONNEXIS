<?php

namespace App\Core\System;

/**
 * One line on the server page: what was measured, and what to do when it is not right.
 */
final readonly class Check
{
    public function __construct(
        public string $label,
        public string $value,
        public CheckState $state = CheckState::Good,
        public ?string $advice = null,
    ) {}

    public static function good(string $label, string $value): self
    {
        return new self($label, $value);
    }

    public static function warning(string $label, string $value, string $advice): self
    {
        return new self($label, $value, CheckState::Warning, $advice);
    }

    public static function bad(string $label, string $value, string $advice): self
    {
        return new self($label, $value, CheckState::Bad, $advice);
    }
}
