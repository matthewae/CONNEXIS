<?php

namespace App\Providers;

use App\Core\Access\AccessControl;
use App\Core\Access\Console\CreateAdministratorCommand;
use App\Core\Access\Console\SynchronizeAccessCommand;
use App\Core\Access\Middleware\EnsureAccountIsActive;
use App\Core\Access\PermissionCatalog;
use App\Core\Approval\ApprovalCatalog;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Backup\Console\BackupCommand;
use App\Core\Backup\Console\RestoreCommand;
use App\Core\Documents\Listeners\ApplyApprovalToDocument;
use App\Core\Documents\Models\Document;
use App\Core\ModuleRegistry\Middleware\EnsureModuleIsActive;
use App\Core\ModuleRegistry\Middleware\EnsureModuleIsEnabled;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Navigation\NavigationComposer;
use App\Core\Projects\CurrentProject;
use App\Core\Projects\Middleware\EnsureProjectIsVisible;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Settings\SettingCatalog;
use App\Core\Settings\Settings;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use ReflectionClass;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn (Application $app): ModuleRegistry => new ModuleRegistry(
            array_map(fn (string $class) => $app->make($class), $app['config']->get('modules.installed')),
        ));
        $this->app->singleton(PermissionCatalog::class);
        $this->app->singleton(SettingCatalog::class);
        $this->app->singleton(ApprovalCatalog::class);
        $this->app->scoped(AccessControl::class);
        $this->app->scoped(Settings::class);
        $this->app->scoped(ModuleActivation::class);
        $this->app->scoped(CurrentProject::class);

        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            foreach ($module->bindings() as $contract => $implementation) {
                $this->app->bind($contract, $implementation);
            }
        }
    }

    public function boot(): void
    {
        // Short names in the database, so that moving a class never orphans stored records.
        Relation::morphMap(['document' => Document::class]);
        Event::listen(ApprovalCompleted::class, ApplyApprovalToDocument::class);

        $this->registerPermissionChecks();
        $this->registerModules();
        $this->registerLivewire();

        View::composer('components.layouts.app', NavigationComposer::class);
        View::composer('pdf.layout', fn (ViewContract $view) => $view->with('company', $this->app->make(CompanyProfile::class)));

        if ($this->app->runningInConsole()) {
            $this->commands([
                SynchronizeAccessCommand::class,
                CreateAdministratorCommand::class,
                BackupCommand::class,
                RestoreCommand::class,
            ]);
        }
    }

    /**
     * Answer every permission check in one place. A project may be passed: $user->can('inventory.view', $project).
     */
    private function registerPermissionChecks(): void
    {
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            if (! $this->app->make(PermissionCatalog::class)->has($ability)) {
                return null;
            }

            $project = $arguments[0] ?? null;

            return $this->app->make(AccessControl::class)
                ->allows($user, $ability, $project instanceof Project ? $project : null);
        });

        // Data that all projects share can be read with a role in any project: can:anywhere,'catalog.view'.
        Gate::define('anywhere', fn (User $user, string $permission): bool => $this->app->make(AccessControl::class)->allowsAnywhere($user, $permission));
        Gate::define('open-catalog', fn (User $user): bool => $this->app->make(AccessControl::class)->allowsAnywhere($user, 'catalog.view'));
    }

    /**
     * Load the routes, pages, migrations, and views that each installed module ships.
     */
    private function registerModules(): void
    {
        foreach ($this->app->make(ModuleRegistry::class)->all() as $key => $module) {
            if (! $this->app->routesAreCached() && is_file($routes = $module->path('routes.php'))) {
                Route::middleware(['web', 'auth', 'project', "module:{$key}"])
                    ->prefix('proyek/{project}')
                    ->group($routes);
            }

            if (! $this->app->routesAreCached() && is_file($routes = $module->path('routes.company.php'))) {
                Route::middleware(['web', 'auth', "company-module:{$key}"])->group($routes);
            }

            Relation::morphMap($module->morphMap());

            foreach ($module->listeners() as [$event, $listener]) {
                Event::listen($event, $listener);
            }

            if (is_dir($module->path('Livewire'))) {
                Livewire::addNamespace($key, classNamespace: (new ReflectionClass($module))->getNamespaceName().'\\Livewire');
            }

            if (is_dir($migrations = $module->path('Database/Migrations'))) {
                $this->loadMigrationsFrom($migrations);
            }

            if (is_dir($views = $module->path('Resources/views'))) {
                $this->loadViewsFrom($views, $key);
            }
        }
    }

    /**
     * Livewire repeats these checks on every action, so access that was withdrawn ends at once.
     */
    private function registerLivewire(): void
    {
        Livewire::addPersistentMiddleware([
            EnsureAccountIsActive::class,
            EnsureProjectIsVisible::class,
            EnsureModuleIsActive::class,
            EnsureModuleIsEnabled::class,
        ]);

        Livewire::addNamespace('access', classNamespace: 'App\\Core\\Access\\Livewire');
        Livewire::addNamespace('approvals', classNamespace: 'App\\Core\\Approval\\Livewire');
        Livewire::addNamespace('audit', classNamespace: 'App\\Core\\Audit\\Livewire');
        Livewire::addNamespace('modules', classNamespace: 'App\\Core\\ModuleRegistry\\Livewire');
        Livewire::addNamespace('costs', classNamespace: 'App\\Core\\Costing\\Livewire');
        Livewire::addNamespace('catalog', classNamespace: 'App\\Core\\Catalog\\Livewire');
        Livewire::addNamespace('documents', classNamespace: 'App\\Core\\Documents\\Livewire');
        Livewire::addNamespace('notifications', classNamespace: 'App\\Core\\Notifications\\Livewire');
        Livewire::addNamespace('pricing', classNamespace: 'App\\Core\\Pricing\\Livewire');
        Livewire::addNamespace('reports', classNamespace: 'App\\Core\\Reporting\\Livewire');
        Livewire::addNamespace('settings', classNamespace: 'App\\Core\\Settings\\Livewire');
        Livewire::addNamespace('system', classNamespace: 'App\\Core\\System\\Livewire');
        Livewire::addNamespace('projects', classNamespace: 'App\\Core\\Projects\\Livewire');
    }
}
