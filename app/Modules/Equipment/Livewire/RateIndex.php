<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Equipment\Actions\SetEquipmentRate;
use App\Modules\Equipment\Actions\UsageCosts;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What projects pay internally for equipment that the company owns, with a history per kind.
 */
class RateIndex extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public string $editingName = '';

    public string $rate = '';

    public string $rate_basis = '';

    public string $effective_from = '';

    public string $project_id = '';

    public function edit(int $itemId): void
    {
        $item = Item::query()->where('tracking', ItemTracking::Unit)->findOrFail($itemId);
        $current = $this->rates()->where('item_id', $item->id)->whereNull('project_id')->where('effective_from', '<=', today())->orderByDesc('effective_from')->first();

        $this->resetValidation();
        $this->fill([
            'editingId' => $item->id,
            'editingName' => $item->name,
            'rate' => $current === null ? '' : IndonesianNumber::format($current->rate),
            'rate_basis' => ($current->rate_basis ?? RateBasis::Day)->value,
            'effective_from' => today()->toDateString(),
            'project_id' => '',
        ]);
        $this->dispatch('open-dialog', name: 'rate');
    }

    public function save(SetEquipmentRate $set, EquipmentAccess $access): void
    {
        $data = $this->validate([
            'rate' => ['required', new IndonesianDecimal(max: '9999999999', exclusiveMin: true)],
            'rate_basis' => ['required', Rule::enum(RateBasis::class)->only(RateBasis::forOwned())],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'project_id' => ['nullable', 'integer'],
        ], attributes: ['rate' => 'tarif', 'rate_basis' => 'cara menghitung', 'effective_from' => 'tanggal mulai berlaku', 'project_id' => 'proyek']);

        $user = auth()->user();
        $priced = $set->handle(
            $user,
            Item::query()->findOrFail($this->editingId),
            (string) IndonesianNumber::parse($data['rate']),
            RateBasis::from($data['rate_basis']),
            Carbon::createFromFormat('!Y-m-d', $data['effective_from']),
            blank($data['project_id']) ? null : $access->projects($user, EquipmentAccess::SET_PRICES)->findOrFail($data['project_id']),
        );

        $this->dispatch('close-dialog', name: 'rate');
        $this->toast("Tarif {$this->editingName} disimpan.".($priced > 0 ? " {$priced} hari pakai yang menunggu sudah dihitung." : ''));
    }

    public function cancel(int $rateId, SetEquipmentRate $set): void
    {
        $set->cancel(auth()->user(), $this->rates()->findOrFail($rateId));
        $this->toast('Rencana tarif dihapus.');
    }

    public function render(EquipmentAccess $access): View
    {
        $this->authorize('anywhere', EquipmentAccess::SEE_PRICES);

        $user = auth()->user();
        $rates = $this->rates()->with('project')->orderByDesc('effective_from')->orderByDesc('id')->get()->groupBy('item_id');
        $owned = EquipmentUnit::query()->where('ownership', Ownership::Owned)->whereIn('status', UnitStatus::active())
            ->selectRaw('item_id, count(*) as units')->groupBy('item_id')->pluck('units', 'item_id');
        $waiting = UsageCosts::missing()
            ->whereIn('equipment_usages.project_id', $access->projects($user, EquipmentAccess::SEE_PRICES)->select('id'))
            ->join('equipment_units', 'equipment_units.id', '=', 'equipment_usages.equipment_unit_id')
            ->selectRaw('equipment_units.item_id, count(*) as days')->groupBy('equipment_units.item_id')->pluck('days', 'item_id');

        return view('equipment::rates.index', [
            'items' => Item::query()->whereKey($owned->keys()->merge($rates->keys())->merge($waiting->keys())->unique())->with('category')->orderBy('name')->get(),
            'rates' => $rates,
            'owned' => $owned,
            'waiting' => $waiting,
            'bases' => RateBasis::forOwned(),
            'canSet' => $access->holds($user, EquipmentAccess::SET_PRICES, null),
            'projects' => $access->projects($user, EquipmentAccess::SET_PRICES)->open()->orderBy('name')->get(['id', 'name']),
        ])->title('Tarif internal alat');
    }

    /**
     * General rates, and those of projects whose internal prices the user may see.
     *
     * @return Builder<EquipmentRate>
     */
    private function rates(): Builder
    {
        $projects = app(EquipmentAccess::class)->projects(auth()->user(), EquipmentAccess::SEE_PRICES)->select('id');

        return EquipmentRate::query()->where(fn (Builder $query) => $query->whereNull('project_id')->orWhereIn('project_id', $projects));
    }
}
