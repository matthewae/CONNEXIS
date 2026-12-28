<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Modules\Equipment\Actions\UsageCosts;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Queries\UsageSheet;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitStatus;
use App\Modules\Procurement\Contracts\RequestedUnits;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The equipment that is in a project now, with everything that needs attention.
 */
class SiteIndex extends Component
{
    private const DAYS = 7;

    #[Locked]
    public Project $project;

    public function render(EquipmentAccess $access, UsageSheet $sheet, RequestFulfilment $requests): View
    {
        $this->authorize(EquipmentAccess::VIEW, $this->project);

        $user = auth()->user();
        $units = EquipmentUnit::query()
            ->whereBelongsTo($this->project)
            ->whereIn('status', UnitStatus::active())
            ->with('item')
            ->get()
            ->sortBy(fn (EquipmentUnit $unit): string => "{$unit->item->name} {$unit->code}")
            ->values();
        $canManage = $access->holds($user, EquipmentAccess::MANAGE, $this->project);
        $isOpen = $this->project->status->isOpen();
        $canManageRentals = $isOpen && $access->holds($user, EquipmentAccess::MANAGE_RENTALS, $this->project) && $access->holds($user, EquipmentAccess::SEE_PRICES, $this->project);

        return view('equipment::site.index', [
            'units' => $units,
            'days' => $this->days($sheet),
            'types' => array_values(array_filter(
                MovementType::recordable(),
                fn (MovementType $type): bool => $access->holds($user, $type->permission(), $this->project) && $units->contains(fn (EquipmentUnit $unit): bool => $type->suits($unit)),
            )),
            'canManage' => $canManage,
            'canRecordUsage' => $isOpen && $canManage,
            'requested' => $isOpen ? $this->requested($requests) : collect(),
            'canSend' => $access->holds($user, EquipmentAccess::MANAGE, null),
            'canRent' => $canManageRentals,
            'arrivals' => $isOpen && $canManage
                ? EquipmentRental::query()->whereBelongsTo($this->project)->whereIn('status', [RentalStatus::Approved, RentalStatus::Running])
                    ->with('items.item', 'items.units')->orderBy('starts_on')->get()
                    ->filter(fn (EquipmentRental $rental): bool => $rental->expected() !== [])
                : collect(),
            'uncosted' => $access->holds($user, EquipmentAccess::SEE_PRICES, $this->project)
                ? UsageCosts::missing()->whereBelongsTo($this->project)->count()
                : 0,
        ])->title('Alat');
    }

    /**
     * The last days, newest first, with how many units still lack a record.
     *
     * @return list<array{date: Carbon, recorded: int, missing: int}>
     */
    private function days(UsageSheet $sheet): array
    {
        $first = today()->subDays(self::DAYS - 1);
        $recorded = EquipmentUsage::query()
            ->whereBelongsTo($this->project)
            ->where('used_on', '>=', $first)
            ->get(['used_on'])
            ->countBy(fn (EquipmentUsage $usage): string => $usage->used_on->toDateString());
        $days = [];

        for ($date = today(); $date->gte($first); $date = $date->copy()->subDay()) {
            $days[] = ['date' => $date, 'recorded' => $recorded->get($date->toDateString(), 0), 'missing' => $sheet->missing($this->project, $date)];
        }

        return $days;
    }

    /**
     * @return Collection<int, array{request: RequestedUnits, item: string}>
     */
    private function requested(RequestFulfilment $requests): Collection
    {
        $open = collect($requests->open($this->project));
        $items = Item::query()->findMany($open->pluck('itemId')->unique(), ['id', 'name']);

        return $open->map(fn (RequestedUnits $request): array => ['request' => $request, 'item' => $items->findOrFail($request->itemId)->name]);
    }
}
