<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitStatus;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything that can happen to a stored rental, except the arrival of units and their rent.
 */
final class ChangeRental
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly SubmitForApproval $submit,
        private readonly RequestFulfilment $requests,
        private readonly RentalProposals $proposals,
    ) {}

    public function submit(User $actor, EquipmentRental $rental): void
    {
        DB::transaction(function () use ($actor, $rental): void {
            $rental = $this->lock($actor, $rental, EquipmentAccess::MANAGE_RENTALS);

            if (! $rental->status->isEditable()) {
                throw new BusinessRuleViolation('Sewa ini sudah diajukan atau sudah selesai diproses.');
            }

            $this->submit->handle($actor, $rental);
            $rental->update(['status' => RentalStatus::Pending]);
        });
    }

    /**
     * What it was going to deliver may be ordered elsewhere again.
     */
    public function cancel(User $actor, EquipmentRental $rental, string $reason): void
    {
        DB::transaction(function () use ($actor, $rental, $reason): void {
            $rental = $this->lock($actor, $rental, EquipmentAccess::MANAGE_RENTALS);

            if (! $rental->status->isEditable() && $rental->status !== RentalStatus::Approved) {
                throw new BusinessRuleViolation(match ($rental->status) {
                    RentalStatus::Pending => 'Tarik pengajuannya dulu sebelum membatalkan sewa.',
                    RentalStatus::Running => 'Alatnya sudah datang. Kembalikan ke vendor, lalu tutup sewanya.',
                    default => 'Sewa ini sudah selesai atau sudah dibatalkan.',
                });
            }

            $rental->update(['status' => RentalStatus::Cancelled]);
            $rental->recordAudit('voided', note: $reason);
            $this->requests->plan($rental, $rental->project, []);
        });
    }

    /**
     * All units went back and all rent is recorded.
     */
    public function close(User $actor, EquipmentRental $rental): void
    {
        DB::transaction(function () use ($actor, $rental): void {
            $rental = $this->lock($actor, $rental, EquipmentAccess::MANAGE_RENTALS);

            if ($rental->status !== RentalStatus::Running) {
                throw new BusinessRuleViolation('Hanya sewa yang sedang berjalan yang bisa ditutup.');
            }

            $remaining = EquipmentUnit::query()
                ->whereIn('equipment_rental_item_id', $rental->items()->select('id'))
                ->whereIn('status', UnitStatus::active())
                ->with('item')
                ->first();

            if ($remaining !== null) {
                throw new BusinessRuleViolation("{$remaining->auditLabel()} belum dikembalikan ke vendor.");
            }

            $this->ensureNothingStayedLonger($rental);

            foreach ($this->proposals->of($rental) as $proposal) {
                if ($proposal->isDue()) {
                    throw new BusinessRuleViolation("Biaya sewa {$proposal->line->item->name} belum dicatat sampai {$proposal->until->translatedFormat('j F Y')}.");
                }
            }

            $rental->update(['status' => RentalStatus::Closed]);
            $rental->recordAudit('closed');
            $this->requests->settle($rental);
        });
    }

    /**
     * A longer rental costs more than was approved, so an approver decides it.
     */
    public function extend(User $actor, EquipmentRental $rental, Carbon $until, string $reason): void
    {
        DB::transaction(function () use ($actor, $rental, $until, $reason): void {
            $rental = $this->lock($actor, $rental, EquipmentAccess::APPROVE_RENTALS);

            if (! $rental->status->isOpen()) {
                throw new BusinessRuleViolation('Sewa ini belum disetujui atau sudah selesai, jadi tidak bisa diperpanjang.');
            }

            if (! $until->gt($rental->ends_on)) {
                throw new BusinessRuleViolation("Pilih tanggal setelah {$rental->ends_on->translatedFormat('j F Y')}.");
            }

            $before = $rental->ends_on->toDateString();
            $rental->updateQuietly(['ends_on' => $until, 'reminded_on' => null]);
            $rental->recordAudit('extended', ['ends_on' => $before], ['ends_on' => $until->toDateString()], $reason);
        });
    }

    /**
     * Days after the agreed period are not charged by themselves, so they must not disappear either.
     */
    private function ensureNothingStayedLonger(EquipmentRental $rental): void
    {
        $left = EquipmentStay::query()
            ->whereHas('unit', fn (Builder $query) => $query->whereIn('equipment_rental_item_id', $rental->items()->select('id')))
            ->whereBelongsTo($rental->project)
            ->max('ends_on');

        if ($left !== null && Carbon::parse($left)->gt($rental->ends_on)) {
            throw new BusinessRuleViolation('Alat terakhir kembali '.Carbon::parse($left)->translatedFormat('j F Y').", setelah masa sewa berakhir {$rental->ends_on->translatedFormat('j F Y')}. Perpanjang dulu masa sewanya, lalu catat biaya hari kelebihannya.");
        }
    }

    private function lock(User $actor, EquipmentRental $rental, string $permission): EquipmentRental
    {
        $locked = EquipmentRental::query()->with('project')->lockForUpdate()->findOrFail($rental->id);
        $this->access->ensure($actor, $permission, $locked->project);

        return $locked;
    }
}
