<?php

namespace App\Core\Navigation;

final readonly class NavLink
{
    public function __construct(
        public string $label,
        public string $url,
        public string $icon,
        public bool $isCurrent,
    ) {}
}
