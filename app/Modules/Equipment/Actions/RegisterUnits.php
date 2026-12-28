<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Procurement\Events\GoodsReceived;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Puts equipment of the company on the list: what it had already, and what it buys.
 */
final class RegisterUnits
{
    /** One purchase line becomes one unit per piece, so a typing error must not flood the list. */
    private const MOST_AT_ONCE = 200;

    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly MovementWriter $writer,
    ) {}

    /**
     * @param  ?Project  $place  null for the store of the company
     * @param  array{item_id: int, moved_on: Carbon, condition: UnitCondition, description: ?string, notes: ?string, acquisition_cost: ?string}  $data  the cost is for one unit
     * @param  non-empty-list<?string>  $serialNumbers  one per unit, null when it has none
     */
    public function handle(User $actor, ?Project $place, array $data, array $serialNumbers): EquipmentMovement
    {
        $this->access->ensure($actor, EquipmentAccess::MANAGE, $place);

        if ($data['moved_on']->isAfter(today())) {
            throw new BusinessRuleViolation('Tanggalnya tidak bisa setelah hari ini.');
        }

        if ($place !== null && ! $place->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan, jadi tidak menerima alat baru.');
        }

        $item = Item::query()->findOrFail($data['item_id']);

        if ($item->tracking !== ItemTracking::Unit) {
            throw new BusinessRuleViolation("{$item->name} dihitung menurut jumlah, jadi dicatat di stok gudang.");
        }

        $cost = $this->access->holds($actor, EquipmentAccess::SET_PRICES, null) ? $data['acquisition_cost'] : null;

        return DB::transaction(fn (): EquipmentMovement => $this->writer->register($actor, $place, $data['moved_on'], Ownership::Owned, array_map(fn (?string $serialNumber): array => [
            'item_id' => $item->id,
            'serial_number' => $serialNumber,
            'description' => $data['description'],
            'condition' => $data['condition'],
            'notes' => $data['notes'],
            'acquisition_cost' => $cost,
        ], $serialNumbers)), attempts: 3);
    }

    /**
     * Equipment that a project bought goes to that project. Runs inside the transaction of the receipt.
     */
    public function fromPurchase(GoodsReceived $event): void
    {
        $units = [];

        foreach ($event->lines as $line) {
            $quantity = BigDecimal::of($line->quantity);
            $count = $quantity->toScale(0, RoundingMode::Down)->toInt();

            if (! $quantity->isEqualTo($count) || $count > self::MOST_AT_ONCE) {
                $name = Item::query()->whereKey($line->itemId)->value('name');

                throw new BusinessRuleViolation($count > self::MOST_AT_ONCE
                    ? "{$name} dicatat satu per satu, paling banyak ".self::MOST_AT_ONCE.' unit sekali terima.'
                    : "{$name} dicatat satu per satu, jadi jumlahnya harus bilangan bulat.");
            }

            foreach ($this->shares($line->totalCost, $count) as $cost) {
                $units[] = ['item_id' => $line->itemId, 'goods_receipt_item_id' => $line->receiptItemId, 'acquisition_cost' => $cost];
            }
        }

        if ($units !== []) {
            $this->writer->register($event->actor, $event->project, $event->receivedOn, Ownership::Owned, $units, ['notes' => "Dari penerimaan {$event->number}"]);
        }
    }

    /**
     * Divide the cost of a line over its units, so that they add up to it again.
     *
     * @return list<string>
     */
    private function shares(string $total, int $count): array
    {
        $shares = [];
        $given = BigDecimal::zero()->toScale(2);

        for ($index = 1; $index <= $count; $index++) {
            $upTo = BigDecimal::of($total)->multipliedBy($index)->dividedBy($count, 2, RoundingMode::HalfUp);
            $shares[] = (string) $upTo->minus($given);
            $given = $upTo;
        }

        return $shares;
    }
}
