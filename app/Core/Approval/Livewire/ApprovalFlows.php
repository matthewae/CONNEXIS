<?php

namespace App\Core\Approval\Livewire;

use App\Core\Access\Models\Role;
use App\Core\Approval\Actions\SaveApprovalSteps;
use App\Core\Approval\ApprovalCatalog;
use App\Core\Approval\ApprovalType;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Lets the company choose which roles approve each kind of document, and in which order.
 */
class ApprovalFlows extends Component
{
    use ShowsBusinessRules;

    private const MAX_STEPS = 5;

    /** @var array<string, list<string>> role ids per document type */
    public array $steps = [];

    public function mount(ApprovalCatalog $catalog): void
    {
        $this->authorize('settings.manage');
        $this->steps = array_map(
            fn (ApprovalType $type): array => array_values($catalog->steps($type)->map(fn (Role $role): string => (string) $role->id)->all()),
            $catalog->all(),
        );
    }

    public function addStep(string $type): void
    {
        if (isset($this->steps[$type]) && count($this->steps[$type]) < self::MAX_STEPS) {
            $this->steps[$type][] = '';
        }
    }

    public function removeStep(string $type, int $index): void
    {
        unset($this->steps[$type][$index]);
        $this->steps[$type] = array_values($this->steps[$type] ?? []);
        $this->resetValidation();
    }

    public function save(string $type, ApprovalCatalog $catalog, SaveApprovalSteps $save): void
    {
        $this->authorize('settings.manage');
        abort_unless(isset($catalog->all()[$type]), 404);

        $this->validate([
            "steps.{$type}" => ['required', 'array', 'max:'.self::MAX_STEPS],
            "steps.{$type}.*" => ['required', 'integer'],
        ], ["steps.{$type}.*.required" => 'Pilih perannya, atau hapus tahap ini.', "steps.{$type}.required" => 'Setidaknya satu peran harus menyetujui.']);

        $save->handle(auth()->user(), $catalog->get($type), array_map(intval(...), $this->steps[$type]));

        $this->toast("Persetujuan {$catalog->get($type)->label} disimpan.");
    }

    public function render(ApprovalCatalog $catalog): View
    {
        $this->authorize('settings.manage');

        $roles = Role::query()->with('permissions')->orderBy('label')->get();

        return view('approvals.flows', [
            'types' => $catalog->all(),
            'roles' => array_map(fn (ApprovalType $type) => $roles->filter(fn (Role $role): bool => $role->checkPermissionTo($type->permission)), $catalog->all()),
            'maxSteps' => self::MAX_STEPS,
        ])->title('Alur persetujuan');
    }
}
