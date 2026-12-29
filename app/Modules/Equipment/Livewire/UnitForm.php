<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Catalog\ItemOptions;
use App\Core\Catalog\ItemTracking;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Equipment\Actions\RegisterUnits;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\UnitCondition;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Puts equipment on the list that the company already had. What it buys or rents arrives by itself.
 */
class UnitForm extends Component
{
    use ShowsBusinessRules;

    private const MOST_AT_ONCE = 100;

    public string $item_id = '';

    /** A project, or UnitIndex::STORE. */
    #[Url(as: 'lokasi')]
    public string $place = '';

    public string $moved_on = '';

    public string $count = '1';

    public string $serial_numbers = '';

    public string $condition = UnitCondition::Good->value;

    public string $description = '';

    public string $acquisition_cost = '';

    public string $notes = '';

    public function mount(EquipmentAccess $access): void
    {
        $this->moved_on = today()->toDateString();

        if ($this->place === '' && $access->holds(auth()->user(), EquipmentAccess::MANAGE, null)) {
            $this->place = UnitIndex::STORE;
        }
    }

    public function save(RegisterUnits $register, EquipmentAccess $access): void
    {
        $data = $this->validate([
            'item_id' => ['required', Rule::exists('items', 'id')->where('is_active', true)],
            'place' => ['required', 'string'],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'count' => ['required', 'integer', 'min:1', 'max:'.self::MOST_AT_ONCE],
            'serial_numbers' => ['nullable', 'string', 'max:5000'],
            'condition' => ['required', Rule::enum(UnitCondition::class)],
            'description' => ['nullable', 'string', 'max:200'],
            'acquisition_cost' => ['nullable', new IndonesianDecimal(max: '999999999999')],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['moved_on.before_or_equal' => 'Tanggalnya tidak bisa setelah hari ini.'], [
            'item_id' => 'alat', 'place' => 'lokasi', 'moved_on' => 'tanggal', 'count' => 'jumlah unit', 'serial_numbers' => 'nomor seri',
            'condition' => 'kondisi', 'description' => 'merek atau tipe', 'acquisition_cost' => 'harga perolehan', 'notes' => 'catatan',
        ]);
        $serialNumbers = array_values(array_filter(array_map(trim(...), explode("\n", $data['serial_numbers'] ?? '')), fn (string $line): bool => $line !== ''));

        if (count($serialNumbers) > (int) $data['count']) {
            $this->addError('serial_numbers', 'Nomor seri lebih banyak daripada jumlah unit. Tulis satu nomor per baris.');

            return;
        }

        if (array_filter($serialNumbers, fn (string $number): bool => mb_strlen($number) > 100) !== []) {
            $this->addError('serial_numbers', 'Satu nomor paling panjang 100 huruf.');

            return;
        }

        $project = $this->project($access);
        $movement = $register->handle(auth()->user(), $project, [
            'item_id' => (int) $data['item_id'],
            'moved_on' => Carbon::createFromFormat('!Y-m-d', $data['moved_on']),
            'condition' => UnitCondition::from($data['condition']),
            'description' => trim($data['description'] ?? '') ?: null,
            'notes' => trim($data['notes'] ?? '') ?: null,
            'acquisition_cost' => blank($data['acquisition_cost']) ? null : IndonesianNumber::parse($data['acquisition_cost']),
        ], array_pad($serialNumbers, (int) $data['count'], null));

        session()->flash('toast', "{$data['count']} unit masuk daftar alat.");
        $this->redirect($movement->url($project));
    }

    public function render(ItemOptions $items, EquipmentAccess $access): View
    {
        $user = auth()->user();
        $projects = $access->projects($user, EquipmentAccess::MANAGE)->open()->orderBy('name')->get(['id', 'name']);
        $canUseStore = $access->holds($user, EquipmentAccess::MANAGE, null);
        abort_unless($canUseStore || $projects->isNotEmpty(), 403);

        return view('equipment::units.form', [
            'options' => $items->all(tracking: ItemTracking::Unit),
            'projects' => $projects,
            'canUseStore' => $canUseStore,
            'conditions' => UnitCondition::cases(),
            'canSetCost' => $access->holds($user, EquipmentAccess::SET_PRICES, null),
        ])->title('Catat alat milik sendiri');
    }

    private function project(EquipmentAccess $access): ?Project
    {
        return $this->place === UnitIndex::STORE
            ? null
            : $access->projects(auth()->user(), EquipmentAccess::MANAGE)->findOrFail($this->place);
    }
}
