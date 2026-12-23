<?php

namespace App\Core\ModuleRegistry;

/**
 * A menu entry. It is displayed only to users who hold the permission.
 */
final readonly class NavItem
{
    public function __construct(
        public string $label,
        public string $route,
        public string $permission,
        public string $icon,
    ) {}
}
