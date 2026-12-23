<?php

namespace App\Core\ModuleRegistry;

use App\Core\Audit\AuditTrail;
use App\Core\ModuleRegistry\Models\Module;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Decides which modules are active for the company and inside a project.
 */
final class ModuleActivation
{
    /** @var array<string, bool>|null */
    private ?array $companyStates = null;

    /** @var array<int, list<string>> */
    private array $projectKeys = [];

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly AuditTrail $audit,
    ) {}

    public function isEnabledForCompany(string $key): bool
    {
        $this->companyStates ??= Module::query()->pluck('is_enabled', 'key')->all();

        return $this->registry->has($key) && ($this->companyStates[$key] ?? true);
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    public function enabledModules(): array
    {
        return array_filter($this->registry->all(), fn (ModuleDefinition $module): bool => $this->isEnabledForCompany($module->key()));
    }

    public function isActive(string $key, Project $project): bool
    {
        return isset($this->activeModules($project)[$key]);
    }

    /**
     * Business modules in use by the project, followed by the supporting modules they need.
     *
     * @return array<string, ModuleDefinition>
     */
    public function activeModules(Project $project): array
    {
        $chosen = $this->chosenKeys($project);
        $active = [];

        foreach ($this->registry->business() as $key => $module) {
            if (in_array($key, $chosen, true) && $this->isEnabledForCompany($key)) {
                $active = [$key, ...$active, ...$this->registry->dependenciesOf($key)];
            }
        }

        return array_intersect_key($this->registry->all(), array_flip($active));
    }

    public function setForProject(Project $project, string $key, bool $active): void
    {
        $this->ensureSwitchable($key);

        if ($active && ! $this->isEnabledForCompany($key)) {
            throw new BusinessRuleViolation('Modul ini sedang dimatikan untuk seluruh perusahaan. Aktifkan dulu di menu Modul.');
        }

        if ($active === in_array($key, $this->chosenKeys($project), true)) {
            return;
        }

        DB::transaction(function () use ($project, $key, $active): void {
            $this->store($project, $key, $active);
            $project->recordAudit($active ? 'module_enabled' : 'module_disabled', after: ['module' => $this->registry->get($key)->name()]);
        });
    }

    public function setForCompany(string $key, bool $enabled): void
    {
        $this->ensureSwitchable($key);

        if ($enabled === $this->isEnabledForCompany($key)) {
            return;
        }

        DB::transaction(function () use ($key, $enabled): void {
            $module = Module::query()->updateOrCreate(['key' => $key], ['is_enabled' => $enabled]);
            $this->audit->record($enabled ? 'enabled' : 'disabled', 'module', $module->id, $this->registry->get($key)->name());
        });

        $this->forget();
    }

    /**
     * New projects start with every module the company uses.
     */
    public function activateDefaults(Project $project): void
    {
        foreach (array_keys($this->registry->business()) as $key) {
            if ($this->isEnabledForCompany($key)) {
                $this->store($project, $key, true);
            }
        }
    }

    /**
     * Keys of the modules chosen for the project, including those switched off for the company.
     *
     * @return list<string>
     */
    private function chosenKeys(Project $project): array
    {
        return $this->projectKeys[$project->id] ??= array_values(Module::query()
            ->whereHas('projects', fn ($query) => $query->whereKey($project->id))
            ->pluck('key')
            ->all());
    }

    private function store(Project $project, string $key, bool $active): void
    {
        $module = Module::query()->firstOrCreate(['key' => $key]);

        $active
            ? $module->projects()->syncWithoutDetaching([$project->id])
            : $module->projects()->detach($project->id);

        $this->forget();
    }

    private function ensureSwitchable(string $key): void
    {
        if ($this->registry->get($key)->isSupporting()) {
            throw new BusinessRuleViolation('Modul pendukung aktif dengan sendirinya selama ada modul yang membutuhkannya.');
        }
    }

    private function forget(): void
    {
        $this->companyStates = null;
        $this->projectKeys = [];
    }
}
