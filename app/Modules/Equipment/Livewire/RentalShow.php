<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Equipment\Actions\ChangeRental;
use App\Modules\Equipment\Actions\ChargeRental;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Equipment\RentalProposal;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

class RentalShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public EquipmentRental $rental;

    public string $cancel_reason = '';

    public string $extended_until = '';

    public string $extension_reason = '';

    #[Locked]
    public ?int $chargeLineId = null;

    public string $charge_until = '';

    public string $charge_quantity = '';

    public string $charge_notes = '';

    #[Locked]
    public ?int $voidingId = null;

    public string $void_reason = '';

    public function submitForApproval(ChangeRental $change): void
    {
        $change->submit(auth()->user(), $this->rental);

        $this->reload('Sewa diajukan. Penyetuju sudah diberi tahu.');
    }

    public function cancel(ChangeRental $change): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $change->cancel(auth()->user(), $this->rental, $data['cancel_reason']);

        $this->reload('Sewa dibatalkan. Alatnya bisa dipesan lagi.');
    }

    public function close(ChangeRental $change): void
    {
        $change->close(auth()->user(), $this->rental);

        $this->reload('Sewa ditutup.');
    }

    public function extend(ChangeRental $change): void
    {
        $data = $this->validate([
            'extended_until' => ['required', 'date_format:Y-m-d'],
            'extension_reason' => ['required', 'string', 'max:300'],
        ], attributes: ['extended_until' => 'tanggal selesai yang baru', 'extension_reason' => 'alasan']);

        $change->extend(auth()->user(), $this->rental, Carbon::createFromFormat('!Y-m-d', $data['extended_until']), $data['extension_reason']);

        $this->reload('Masa sewa diperpanjang.');
    }

    public function openCharge(int $lineId, RentalProposals $proposals, EquipmentAccess $access): void
    {
        abort_unless($access->canCharge(auth()->user(), $this->project), 403);

        $proposal = $proposals->for($this->line($lineId));

        if ($proposal === null) {
            return;
        }

        $this->resetValidation();
        $this->fill([
            'chargeLineId' => $lineId,
            'charge_until' => $proposal->until->toDateString(),
            'charge_quantity' => IndonesianNumber::format($proposal->quantity),
            'charge_notes' => '',
        ]);
        $this->dispatch('open-dialog', name: 'charge');
    }

    /**
     * Another last day means another number of days.
     */
    public function updatedChargeUntil(): void
    {
        $proposal = $this->proposal();

        if ($proposal !== null) {
            $this->charge_quantity = IndonesianNumber::format($proposal->quantity);
        }
    }

    public function charge(ChargeRental $charge): void
    {
        $data = $this->validate([
            'charge_until' => ['required', 'date_format:Y-m-d'],
            'charge_quantity' => ['required', new IndonesianDecimal(max: '999999')],
            'charge_notes' => ['nullable', 'string', 'max:300'],
        ], attributes: ['charge_until' => 'tanggal', 'charge_quantity' => 'jumlah', 'charge_notes' => 'keterangan']);

        $charge->handle(
            auth()->user(),
            $this->line((int) $this->chargeLineId),
            Carbon::createFromFormat('!Y-m-d', $data['charge_until']),
            (string) IndonesianNumber::parse($data['charge_quantity']),
            trim($data['charge_notes'] ?? '') ?: null,
        );

        $this->reload('Biaya sewa dicatat ke proyek.');
    }

    public function openVoid(int $chargeId): void
    {
        $this->authorize(EquipmentAccess::APPROVE_RENTALS, $this->project);
        $this->resetValidation();
        $this->voidingId = $this->rental->charges()->findOrFail($chargeId)->id;
        $this->void_reason = '';
        $this->dispatch('open-dialog', name: 'void');
    }

    public function voidCharge(ChargeRental $charge): void
    {
        $data = $this->validate(['void_reason' => ['required', 'string', 'max:300']], attributes: ['void_reason' => 'alasan']);

        $charge->cancel(auth()->user(), $this->rental->charges()->findOrFail($this->voidingId), $data['void_reason']);

        $this->reload('Biaya sewa dibatalkan.');
    }

    public function render(EquipmentAccess $access, RentalProposals $proposals, CompanyProfile $company): View
    {
        $user = auth()->user();
        abort_unless($this->rental->project_id === $this->project->id && $this->rental->setRelation('project', $this->project)->canBeOpenedBy($user), 404);

        $this->rental->load('items.item', 'items.units.project', 'vendor', 'author');
        $status = $this->rental->status;
        $canManage = $user->can(EquipmentAccess::MANAGE_RENTALS, $this->project);
        $canSeePrices = $user->can(EquipmentAccess::SEE_PRICES, $this->project);
        $units = $this->rental->items->flatMap(fn (EquipmentRentalItem $line) => $line->units->each(fn (EquipmentUnit $unit) => $unit->setRelation('item', $line->item)));
        $canReceive = $status->isOpen() && $user->can(EquipmentAccess::MANAGE, $this->project);
        $due = $canSeePrices && $status === RentalStatus::Running
            ? array_filter($proposals->of($this->rental), fn (RentalProposal $proposal): bool => $proposal->isDue())
            : [];
        $areAllBack = $units->isNotEmpty() && $units->every(fn (EquipmentUnit $unit): bool => ! $unit->status->isActive());

        return view('equipment::rentals.show', [
            'units' => $units,
            'expected' => $status->isOpen() ? $this->rental->expected() : [],
            'canSeePrices' => $canSeePrices,
            'canChange' => $canManage && $canSeePrices && $status->isEditable(),
            'canReceive' => $canReceive,
            'canReturn' => $canReceive && $units->contains(fn (EquipmentUnit $unit): bool => in_array($unit->status, [UnitStatus::Available, UnitStatus::InRepair], true)),
            'returnUrl' => route('equipment.movements.create', [$this->project, MovementType::ReturnToVendor->slug()]),
            'canPrint' => $canSeePrices && $status->isIssued() && $user->can(EquipmentAccess::EXPORT_RENTALS, $this->project),
            'canCancel' => $canManage && ($status->isEditable() || $status === RentalStatus::Approved),
            'canExtend' => $status->isOpen() && $user->can(EquipmentAccess::APPROVE_RENTALS, $this->project),
            'canClose' => $canManage && $status === RentalStatus::Running && $areAllBack,
            'proposals' => $due,
            'canCharge' => $access->canCharge($user, $this->project),
            'charges' => $canSeePrices ? $this->rental->charges()->with('item.item', 'author')->get() : collect(),
            'canVoid' => $status->isOpen() && $user->can(EquipmentAccess::APPROVE_RENTALS, $this->project),
            'chosen' => $this->chargeLineId === null ? null : $this->proposal(),
            'isCompanyUnnamed' => $company->name() === '',
        ])->title($this->rental->number);
    }

    /**
     * What the calendar says for the line and the day that are chosen in the dialog.
     */
    private function proposal(): ?RentalProposal
    {
        if ($this->chargeLineId === null || ! auth()->user()->can(EquipmentAccess::SEE_PRICES, $this->project)) {
            return null;
        }

        $line = $this->line($this->chargeLineId);
        $latest = app(RentalProposals::class)->for($line);
        $until = Carbon::canBeCreatedFromFormat($this->charge_until, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $this->charge_until) : null;

        return $latest === null || $until === null || ! $until->between($latest->from, $latest->until) ? $latest : app(RentalProposals::class)->for($line, $until);
    }

    private function line(int $id): EquipmentRentalItem
    {
        return $this->rental->items()->with('item')->findOrFail($id)->setRelation('rental', $this->rental);
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('equipment.rentals.show', [$this->project, $this->rental]);
    }
}
