<?php

namespace Tests\Fixtures\Modules\Sample;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;

/**
 * A module that exists only in tests. It proves that a new module works without changing Core.
 */
final class SampleModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'sample';
    }

    public function name(): string
    {
        return 'Modul contoh';
    }

    public function description(): string
    {
        return 'Dipakai untuk pengujian.';
    }

    public function dependencies(): array
    {
        return ['inventory'];
    }

    public function permissionGroups(): array
    {
        return [
            new PermissionGroup('sample', 'Contoh',
                view: [DefaultRole::SiteSupervisor],
                manage: [DefaultRole::ProjectManager],
            ),
        ];
    }

    public function navigation(): array
    {
        return [new NavItem('Menu contoh', 'sample.index', 'sample.view', 'cube')];
    }

    public function companyNavigation(): array
    {
        return [new NavItem('Data contoh', 'sample-data.index', 'sample.view', 'cube')];
    }
}
