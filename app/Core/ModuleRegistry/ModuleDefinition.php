<?php

namespace App\Core\ModuleRegistry;

use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Settings\SettingDefinition;
use ReflectionClass;

/**
 * Describes one module to the application.
 *
 * Core reads routes.php and the Database/Migrations and Resources/views folders next to the class
 * when they exist. A module therefore needs no changes in Core.
 */
abstract class ModuleDefinition
{
    abstract public function key(): string;

    abstract public function name(): string;

    abstract public function description(): string;

    public function icon(): string
    {
        return 'cube';
    }

    /**
     * Keys of the modules this one needs.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return [];
    }

    /**
     * Supporting modules have no switch of their own. They are active while a business module needs them.
     */
    public function isSupporting(): bool
    {
        return false;
    }

    /**
     * @return list<PermissionGroup>
     */
    public function permissionGroups(): array
    {
        return [];
    }

    /**
     * Business rules of this module that the company can change.
     *
     * @return list<SettingDefinition>
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * Documents of this module that need approval.
     *
     * @return list<ApprovalType>
     */
    public function approvalTypes(): array
    {
        return [];
    }

    /**
     * @return list<NavItem>
     */
    public function navigation(): array
    {
        return [];
    }

    public function path(string $file = ''): string
    {
        $directory = dirname((string) (new ReflectionClass($this))->getFileName());

        return $file === '' ? $directory : $directory.DIRECTORY_SEPARATOR.$file;
    }
}
