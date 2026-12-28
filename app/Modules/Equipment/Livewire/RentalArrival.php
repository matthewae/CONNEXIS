<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Equipment\Actions\ReceiveRental;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\UnitCondition;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Rented equipment arrives on site. Whoever receives it needs no right to see the rental itself, so this
 * page shows no prices.
 */
class RentalArrival extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public EquipmentRental $rental;

    public string $moved_on = '';

    public string $handed_by = '';

    public string $received_by = '';

    public string $notes = '';

    /** @var array<string, array{line_id: int, arrived: bool, serial_number: string, condition: string}> one per unit that is still expected */
    public array $rows = [];

    public function mount(): void
    {
        $this->ensureAllowed();
        $this->moved_on = today()->toDateString();
        $this->received_by = auth()->user()->name;

        foreach ($this->rental->load('items.units')->expected() as $lineId => $count) {
            for ($index = 0; $index < $count; $index++) {
                $this->rows["{$lineId}-{$index}"] = ['line_id' => $lineId, 'arrived' => true, 'serial_number' => '', 'condition' => UnitCondition::Good->value];
            }
        }
    }

    public function save(ReceiveRental $receive): void
    {
        $data = $this->validate([
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'handed_by' => ['nullable', 'string', 'max:120'],
            'received_by' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'rows' => ['array', 'max:500'],
            'rows.*.line_id' => ['required', 'integer', Rule::exists('equipment_rental_items', 'id')->where('equipment_rental_id', $this->rental->id)],
            'rows.*.arrived' => ['boolean'],
            'rows.*.serial_number' => ['nullable', 'string', 'max:100'],
            'rows.*.condition' => ['required', Rule::enum(UnitCondition::class)],
        ], ['moved_on.before_or_equal' => 'Tanggalnya tidak bisa setelah hari ini.'], [
            'moved_on' => 'tanggal', 'handed_by' => 'pengantar', 'received_by' => 'penerima', 'notes' => 'catatan', 'rows.*.serial_number' => 'nomor seri',
        ]);
        $arrivals = array_values(array_map(fn (array $row): array => [
            'line_id' => (int) $row['line_id'],
            'serial_number' => trim($row['serial_number'] ?? '') ?: null,
            'condition' => UnitCondition::from($row['condition']),
        ], array_filter($data['rows'], fn (array $row): bool => (bool) $row['arrived'])));

        if ($arrivals === []) {
            $this->addError('rows', 'Centang paling sedikit satu alat yang datang.');

            return;
        }

        $movement = $receive->handle(auth()->user(), $this->rental, [
            'moved_on' => Carbon::createFromFormat('!Y-m-d', $data['moved_on']),
            'handed_by' => trim($data['handed_by'] ?? '') ?: null,
            'received_by' => trim($data['received_by']),
            'notes' => trim($data['notes'] ?? '') ?: null,
        ], $arrivals);

        session()->flash('toast', count($arrivals).' alat sewa dicatat datang. Masa sewanya mulai dihitung.');
        $this->redirect($movement->url($this->project));
    }

    public function render(): View
    {
        $this->ensureAllowed();
        $this->rental->load('vendor', 'items.item', 'items.units');

        return view('equipment::rentals.arrival', [
            'lines' => $this->rental->items->keyBy('id'),
            'conditions' => UnitCondition::cases(),
            'back' => auth()->user()->can(EquipmentAccess::VIEW_RENTALS, $this->project)
                ? route('equipment.rentals.show', [$this->project, $this->rental])
                : route('equipment.site.index', $this->project),
        ])->title("Kedatangan {$this->rental->number}");
    }

    private function ensureAllowed(): void
    {
        $this->authorize(EquipmentAccess::MANAGE, $this->project);
        abort_unless($this->rental->project_id === $this->project->id && $this->rental->status->isOpen(), 404);
    }
}
