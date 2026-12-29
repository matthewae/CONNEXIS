<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Equipment\Actions\CancelMovement;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentMovementItem;
use App\Modules\Equipment\MovementType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A movement can be opened from the project that gave the units away and from the one that got them.
 */
class MovementShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public ?Project $project = null;

    #[Locked]
    public EquipmentMovement $movement;

    public string $cancel_reason = '';

    public function mount(EquipmentMovement $movement, ?Project $project = null): void
    {
        $this->movement = $movement;
        $this->project = $project?->exists ? $project : null;
    }

    public function cancel(CancelMovement $cancel): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $cancel->handle(auth()->user(), $this->movement, $data['cancel_reason']);

        session()->flash('toast', 'Catatan dibatalkan. Alatnya kembali ke keadaan sebelumnya.');
        $this->redirect($this->movement->url($this->project));
    }

    public function render(EquipmentAccess $access): View
    {
        $user = auth()->user();
        abort_unless($this->movement->isShownIn($this->project) && $this->movement->canBeOpenedBy($user), 404);

        $lines = $this->movement->items()->with('unit.item')->get();
        $isPurchase = $this->movement->type === MovementType::Register && $lines->contains(fn (EquipmentMovementItem $line): bool => $line->unit->goods_receipt_item_id !== null);

        return view('equipment::movements.show', [
            'lines' => $lines,
            'type' => $this->movement->type,
            'canCancel' => ! $this->movement->isCancelled() && ! $isPurchase
                && $access->holds($user, EquipmentAccess::APPROVE, $this->movement->project_id === null ? null : $this->movement->loadMissing('project')->project),
            'hasAttachments' => $this->movement->project_id !== null,
        ])->title($this->movement->number);
    }
}
