<?php

namespace App\Core\ModuleRegistry;

/**
 * A menu entry. It is displayed only to users who hold the permission.
 *
 * The entry is marked as the current page on its own route and on the routes in $currentWhen, which
 * may contain a wildcard such as "procurement.orders.*".
 */
final readonly class NavItem
{
    /**
     * @param  list<string>  $currentWhen
     */
    public function __construct(
        public string $label,
        public string $route,
        public string $permission,
        public string $icon,
        public array $currentWhen = [],
    ) {}
}
