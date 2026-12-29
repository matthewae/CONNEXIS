<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Procurement\Contracts\RequestedUnits;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Records one kind of movement for units that are at one place.
 */
class MovementForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?Project $project = null;

    #[Locked]
    public MovementType $movementType;

    /** A project, or UnitIndex::STORE. */
    public string $destination = '';

    public string $requisition_id = '';

    public string $moved_on = '';

    public string $handed_by = '';

    public string $received_by = '';

    public string $due_on = '';

    public string $notes = '';

    /** @var array<int, array{selected: bool, condition: string, notes: string}> by unit */
    public array $rows = [];

    public function mount(string $type, ?Project $project = null): void
    {
        $this->movementType = MovementType::fromSlug($type) ?? abort(404);
        $this->project = $project?->exists ? $project : null;
        $this->ensureAllowed();

        $chosen = request()->integer('alat');
        $this->moved_on = today()->toDateString();

        foreach ($this->units() as $unit) {
            $this->rows[$unit->id] = ['selected' => $unit->id === $chosen, 'condition' => $unit->condition->value, 'notes' => ''];
        }

        $this->suggestPeople($chosen);

        if ($this->movementType === MovementType::Transfer) {
            [$destination, $requisition] = [request()->query('ke'), request()->query('permintaan')];
            $this->destination = is_scalar($destination) && $destination !== '' ? (string) $destination : ($this->project === null ? '' : UnitIndex::STORE);
            $this->requisition_id = is_scalar($requisition) ? (string) $requisition : '';
        }
    }

    public function updatedDestination(): void
    {
        $this->requisition_id = '';
    }

    public function save(RecordMovement $record): void
    {
        $type = $this->movementType;
        $data = $this->validate([
            'destination' => [Rule::requiredIf($type === MovementType::Transfer), 'nullable', 'string'],
            'requisition_id' => ['nullable', 'integer'],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'handed_by' => ['nullable', 'string', 'max:120'],
            'received_by' => [Rule::requiredIf($type === MovementType::Issue), 'nullable', 'string', 'max:120'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:moved_on'],
            'notes' => [Rule::requiredIf($type->needsReason()), 'nullable', 'string', 'max:500'],
            'rows' => ['array'],
            'rows.*.selected' => ['boolean'],
            'rows.*.condition' => ['required', Rule::enum(UnitCondition::class)],
            'rows.*.notes' => ['nullable', 'string', 'max:300'],
        ], [
            'moved_on.before_or_equal' => 'Tanggalnya tidak bisa setelah hari ini.',
            'due_on.after_or_equal' => 'Tanggal kembali tidak bisa sebelum tanggal diserahkan.',
            'received_by.required' => 'Tulis nama yang menerima alatnya.',
            'notes.required' => 'Tulis alasan atau keterangannya.',
        ], ['destination' => 'tujuan', 'moved_on' => 'tanggal', 'handed_by' => 'yang menyerahkan', 'received_by' => 'yang menerima', 'due_on' => 'tanggal kembali', 'notes' => 'keterangan', 'rows.*.notes' => 'catatan alat']);

        $lines = [];

        foreach ($data['rows'] as $id => $row) {
            if ($row['selected']) {
                $lines[] = ['unit_id' => (int) $id, 'condition' => UnitCondition::from($row['condition']), 'notes' => trim($row['notes'] ?? '') ?: null];
            }
        }

        if ($lines === []) {
            $this->addError('rows', 'Pilih paling sedikit satu alat.');

            return;
        }

        $movement = $record->handle(auth()->user(), $type, $this->project, [
            'moved_on' => Carbon::createFromFormat('!Y-m-d', $data['moved_on']),
            'to_project_id' => $type === MovementType::Transfer && $data['destination'] !== UnitIndex::STORE ? (int) $data['destination'] : null,
            'requisition_id' => filled($data['requisition_id']) ? (int) $data['requisition_id'] : null,
            'handed_by' => trim($data['handed_by'] ?? '') ?: null,
            'received_by' => trim($data['received_by'] ?? '') ?: null,
            'due_on' => filled($data['due_on']) ? Carbon::createFromFormat('!Y-m-d', $data['due_on']) : null,
            'notes' => trim($data['notes'] ?? '') ?: null,
        ], $lines);

        session()->flash('toast', "{$type->label()}: ".count($lines).' alat dicatat.');
        $this->redirect($movement->url($this->project));
    }

    public function render(EquipmentAccess $access): View
    {
        $this->ensureAllowed();
        $isTransfer = $this->movementType === MovementType::Transfer;
        $requests = $isTransfer ? $this->requests($access) : collect();
        $wanted = $requests->get((int) $this->requisition_id, collect())->pluck('itemId')->all();
        $units = $this->units();

        return view('equipment::movements.form', [
            'type' => $this->movementType,
            'units' => $units->sortByDesc(fn (EquipmentUnit $unit): bool => in_array($unit->item_id, $wanted, true)),
            'wanted' => $wanted,
            'conditions' => UnitCondition::cases(),
            'destinations' => $isTransfer
                ? $access->projects(auth()->user(), EquipmentAccess::VIEW)->open()->whereKeyNot($this->project?->id)->orderBy('name')->get(['id', 'name'])
                : null,
            'requests' => $requests->map(fn (Collection $lines): string => $this->describe($lines, $units)),
        ])->title($this->movementType->action());
    }

    private function ensureAllowed(): void
    {
        $this->authorize($this->movementType->permission(), $this->project ?? []);
    }

    /**
     * @return EloquentCollection<int, EquipmentUnit>
     */
    private function units(): EloquentCollection
    {
        return EquipmentUnit::query()
            ->where('project_id', $this->project?->id)
            ->whereIn('status', $this->movementType->startsFrom())
            ->with('item')
            ->get()
            ->filter(fn (EquipmentUnit $unit): bool => $this->movementType->suits($unit))
            ->sortBy(fn (EquipmentUnit $unit): string => "{$unit->item->name} {$unit->code}")
            ->values();
    }

    /**
     * What the destination has asked for and this place has.
     *
     * @return Collection<int, Collection<int, RequestedUnits>> by request
     */
    private function requests(EquipmentAccess $access): Collection
    {
        $project = ctype_digit($this->destination) ? $access->projects(auth()->user(), EquipmentAccess::VIEW)->find($this->destination) : null;

        if ($project === null) {
            return collect();
        }

        $here = $this->units()->pluck('item_id')->all();

        return collect(app(RequestFulfilment::class)->open($project))
            ->filter(fn (RequestedUnits $request): bool => in_array($request->itemId, $here, true))
            ->groupBy('requisitionId');
    }

    /**
     * @param  Collection<int, RequestedUnits>  $lines  of one request
     * @param  EloquentCollection<int, EquipmentUnit>  $units
     */
    private function describe(Collection $lines, EloquentCollection $units): string
    {
        $names = $units->pluck('item.name', 'item_id');

        return "{$lines->firstOrFail()->number}: ".$lines->map(fn (RequestedUnits $request): string => "{$request->count} {$names[$request->itemId]}")->join(', ');
    }

    /**
     * The one who records it is usually on one side of the handover.
     */
    private function suggestPeople(int $chosenId): void
    {
        $name = auth()->user()->name;

        match ($this->movementType) {
            MovementType::Transfer, MovementType::Issue, MovementType::Repair, MovementType::ReturnToVendor => $this->handed_by = $name,
            MovementType::Return, MovementType::Repaired => $this->received_by = $name,
            default => null,
        };

        if ($this->movementType === MovementType::Return) {
            $this->handed_by = (string) $this->units()->find($chosenId)?->holder_name;
        }
    }
}
