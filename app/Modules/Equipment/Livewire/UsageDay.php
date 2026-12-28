<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\Queries\UsageSheet;
use App\Modules\Equipment\UsageDayInput;
use App\Modules\Equipment\UsageState;
use App\Modules\Equipment\UsageWindow;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What every unit in a project did on one day. The rows live in the browser and are sent once, so they
 * can be filled in on site without a good signal.
 */
class UsageDay extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public string $date;

    public function mount(): void
    {
        $this->day();
    }

    /**
     * @param  array<mixed>  $rows
     * @return array{errors: array<int, string>}
     */
    public function save(array $rows, RecordUsage $record): array
    {
        $input = UsageDayInput::read($rows);

        if ($input->errors === []) {
            $count = $record->handle(auth()->user(), $this->project, $this->day(), $input->changes);
            $this->toast($count === 0 ? 'Tidak ada yang berubah.' : "Pemakaian {$count} alat disimpan.");
        }

        return ['errors' => $input->errors];
    }

    public function render(UsageSheet $sheet, UsageWindow $window): View
    {
        $this->authorize(EquipmentAccess::VIEW, $this->project);

        $user = auth()->user();
        $day = $this->day();
        $units = $sheet->units($this->project, $day);
        $usages = $sheet->usages($this->project, $day)->keyBy('equipment_unit_id');

        return view('equipment::usage.day', [
            'day' => $day,
            'units' => $units,
            'usages' => $usages,
            'isEditing' => $units->isNotEmpty() && $window->isOpenFor($user, $this->project, $day),
            'lastDay' => $window->lastDay($this->project, $day),
            'canManage' => $user->can(EquipmentAccess::MANAGE, $this->project),
            'states' => UsageState::cases(),
            'rows' => $this->rows($units, $usages, $sheet->paidByHour($this->project, $day, $units), $sheet->inRepair($day, array_values($units->modelKeys()))),
            'draft' => "alat.{$user->id}.{$this->project->id}.{$this->date}",
        ])->title('Pemakaian alat '.$day->translatedFormat('j F Y'));
    }

    /**
     * @param  Collection<int, EquipmentUnit>  $units
     * @param  Collection<int, EquipmentUsage>  $usages  by unit
     * @param  array<int, true>  $paidByHour
     * @param  array<int, true>  $inRepair
     * @return list<array{id: int, name: string, detail: string, needsHours: bool, isInRepair: bool, saved: ?array{state: string, hours: ?string, notes: ?string}}>
     */
    private function rows(Collection $units, Collection $usages, array $paidByHour, array $inRepair): array
    {
        return array_values($units->map(fn (EquipmentUnit $unit): array => [
            'id' => $unit->id,
            'name' => $unit->item->name,
            'detail' => collect([$unit->code, $unit->description, $unit->holder_name, isset($inRepair[$unit->id]) ? 'sedang diperbaiki' : null])->filter()->join(', '),
            'needsHours' => isset($paidByHour[$unit->id]),
            'isInRepair' => isset($inRepair[$unit->id]),
            'saved' => $usages->get($unit->id)?->entry()->forPage(),
        ])->all());
    }

    private function day(): Carbon
    {
        $day = Carbon::canBeCreatedFromFormat($this->date, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $this->date) : null;

        return $day?->toDateString() === $this->date ? $day : abort(404);
    }
}
