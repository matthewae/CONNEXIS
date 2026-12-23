<?php

namespace App\Core\Reporting;

/**
 * One column of an Excel file.
 */
final readonly class SheetColumn
{
    private function __construct(
        public string $title,
        public string $key,
        public SheetColumnType $type,
        public int $width,
    ) {}

    public static function text(string $title, string $key, int $width = 24): self
    {
        return new self($title, $key, SheetColumnType::Text, $width);
    }

    public static function date(string $title, string $key): self
    {
        return new self($title, $key, SheetColumnType::Date, 14);
    }

    public static function quantity(string $title, string $key): self
    {
        return new self($title, $key, SheetColumnType::Quantity, 14);
    }

    public static function money(string $title, string $key): self
    {
        return new self($title, $key, SheetColumnType::Money, 18);
    }
}
