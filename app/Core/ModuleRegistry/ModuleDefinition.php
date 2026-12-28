<?php

namespace App\Core\ModuleRegistry;

use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Costing\CostSource;
use App\Core\Reporting\Report;
use App\Core\Settings\SettingDefinition;
use App\Core\System\NightlyCheck;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

/**
 * Describes one module to the application.
 *
 * Core reads routes.php and the Livewire, Database/Migrations, and Resources/views folders next to the
 * class when they exist. A module therefore needs no changes in Core.
 *
 * Pages in routes.php belong to one project. Pages about data that all projects share, such as the
 * workers of the company, are in routes.company.php.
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

    /**
     * Menu entries for the pages in routes.company.php. They are displayed to users who hold the
     * permission for the company or in at least one project.
     *
     * @return list<NavItem>
     */
    public function companyNavigation(): array
    {
        return [];
    }

    /**
     * Short names under which records of this module are referred to in the database, so that moving
     * a class never orphans them.
     *
     * @return array<string, class-string<Model>>
     */
    public function morphMap(): array
    {
        return [];
    }

    /**
     * What this module does when something happens in Core or in a module it depends on.
     *
     * @return list<array{class-string, class-string}> pairs of event and listener
     */
    public function listeners(): array
    {
        return [];
    }

    /**
     * Classes that fulfil the contracts this module offers to other modules.
     *
     * @return array<class-string, class-string>
     */
    public function bindings(): array
    {
        return [];
    }

    /**
     * What this module verifies once every night.
     *
     * @return list<class-string<NightlyCheck>>
     */
    public function nightlyChecks(): array
    {
        return [];
    }

    /**
     * Reports of one project that can be printed.
     *
     * @return list<class-string<Report>>
     */
    public function reports(): array
    {
        return [];
    }

    /**
     * Explains the costs of this module to the recap of all costs. Needed when a cost is not counted in
     * the unit of its item, or is recorded later than the work.
     *
     * @return ?class-string<CostSource>
     */
    public function costSource(): ?string
    {
        return null;
    }

    public function path(string $file = ''): string
    {
        $directory = dirname((string) (new ReflectionClass($this))->getFileName());

        return $file === '' ? $directory : $directory.DIRECTORY_SEPARATOR.$file;
    }
}
