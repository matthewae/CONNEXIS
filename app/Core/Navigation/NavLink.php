<?php

namespace App\Core\Navigation;

/**
 * One entry of the menu. "Waiting" counts what needs action by the user, "unread" only what is new.
 */
final readonly class NavLink
{
    public function __construct(
        public string $label,
        public string $url,
        public string $icon,
        public bool $isCurrent,
        public ?string $section = null,
        public int $waiting = 0,
        public int $unread = 0,
    ) {}
}
