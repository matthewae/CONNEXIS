<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Equipment\Actions\ChangeUnit;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovementItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UsageState;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One unit with everything that happened to it.
 */
class UnitShow extends Component
{
    use ShowsBusinessRules;

    private const RECENT_USAGES = 14;

    #[Locked]
    public EquipmentUnit $unit;

    #[Locked]
    public bool $showsAllUsages = false;

    public string $serial_number = '';

    public string $description = '';

    public string $notes = '';

    public string $acquisition_cost = '';

    public function mount(): void
    {
        $this->fill([
            'serial_number' => (string) $this->unit->serial_number,
            'description' => (string) $this->unit->description,
            'notes' => (string) $this->unit->notes,
        ]);
    }

    public function save(ChangeUnit $change): void
    {
        $data = $this->validate([
            'serial_number' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], attributes: ['serial_number' => 'nomor seri', 'description' => 'merek atau tipe', 'notes' => 'catatan']);

        $change->handle(auth()->user(), $this->unit, [
            'serial_number' => trim($data['serial_number'] ?? '') ?: null,
            'description' => trim($data['description'] ?? '') ?: null,
            'notes' => trim($data['notes'] ?? '') ?: null,
        ]);
        $this->dispatch('close-dialog', name: 'edit');
        $this->toast('Data alat disimpan.');
    }

    public function saveCost(ChangeUnit $change): void
    {
        $data = $this->validate(['acquisition_cost' => ['nullable', new IndonesianDecimal(max: '999999999999')]], attributes: ['acquisition_cost' => 'harga perolehan']);

        $change->cost(auth()->user(), $this->unit, blank($data['acquisition_cost']) ? null : IndonesianNumber::parse($data['acquisition_cost']));
        $this->reset('acquisition_cost');
        $this->dispatch('close-dialog', name: 'cost');
        $this->toast('Harga perolehan disimpan.');
    }

    public function showAllUsages(): void
    {
        $this->showsAllUsages = true;
    }

    public function render(EquipmentAccess $access): View
    {
        $user = auth()->user();
        abort_unless($access->visible($user)->whereKey($this->unit->id)->exists(), 404);

        $this->unit->load('item.category', 'project', 'rentalItem.rental.vendor', 'rentalItem.rental.project');
        $rental = $this->unit->rentalItem?->rental;
        $projects = $access->projects($user, EquipmentAccess::VIEW)->select('id');
        $usages = fn (): Builder => EquipmentUsage::query()->whereBelongsTo($this->unit, 'unit')->whereIn('project_id', $projects);
        $worked = $usages()->whereIn('state', UsageState::working())->get(['state', 'hours']);

        return view('equipment::units.show', [
            'history' => EquipmentMovementItem::query()
                ->whereBelongsTo($this->unit, 'unit')
                ->with('movement.fromProject', 'movement.toProject', 'movement.project', 'movement.author')
                ->get()
                ->sortByDesc(fn (EquipmentMovementItem $line): string => $line->movement->moved_on->toDateString().sprintf('%010d', $line->equipment_movement_id))
                ->values(),
            'movements' => $access->movementsFor($user, $this->unit),
            'usages' => $usages()->with('project')->latest('used_on')->latest('id')->limit($this->showsAllUsages ? 1000 : self::RECENT_USAGES)->get(),
            'usageCount' => $usages()->count(),
            'daysUsed' => $worked->sum(fn (EquipmentUsage $usage): float => (float) $usage->state->days()),
            'hoursUsed' => $worked->sum(fn (EquipmentUsage $usage): float => (float) $usage->hours),
            'rental' => $rental !== null && $rental->canBeOpenedBy($user) ? $rental : null,
            'canEdit' => $this->unit->status->isActive() && $access->holds($user, EquipmentAccess::MANAGE, $this->unit->project),
            'canSeeCost' => $this->unit->ownership === Ownership::Owned && $access->holds($user, EquipmentAccess::SEE_PRICES, null),
            'canSetCost' => $this->unit->ownership === Ownership::Owned && $access->holds($user, EquipmentAccess::SET_PRICES, null),
        ])->title("{$this->unit->code} {$this->unit->item->name}");
    }
}
