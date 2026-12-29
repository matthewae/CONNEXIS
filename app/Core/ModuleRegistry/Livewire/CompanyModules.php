<?php

namespace App\Core\ModuleRegistry\Livewire;

use App\Core\ModuleRegistry\Models\Module;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CompanyModules extends Component
{
    use ShowsBusinessRules;

    public function toggle(string $key, bool $enabled, ModuleActivation $modules, ModuleRegistry $registry): void
    {
        $this->authorize('modules.manage');
        abort_unless($registry->has($key), 404);

        $modules->setForCompany($key, $enabled);

        $this->toast('Modul '.$registry->get($key)->name().($enabled ? ' bisa dipakai lagi.' : ' dimatikan di semua proyek. Datanya tetap tersimpan.'));
    }

    public function render(ModuleActivation $modules, ModuleRegistry $registry): View
    {
        return view('modules.company', [
            'registry' => $registry,
            'modules' => $modules,
            'projectCounts' => Module::query()->withCount('projects')->pluck('projects_count', 'key'),
        ])->title('Modul');
    }
}
