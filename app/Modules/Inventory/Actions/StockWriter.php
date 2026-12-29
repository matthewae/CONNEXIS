<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Inventory\Contracts\MovementType;
use App\Modules\Inventory\Contracts\StockReceipt;
use App\Modules\Inventory\Contracts\StockReceiptLine;
use App\Modules\Inventory\Contracts\StockRecorder;
use App\Modules\Inventory\LowStockNotifier;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\StockChange;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only class that writes the stock book. It adds movements and keeps the balances next to them,
 * always inside the transaction of the caller. It never lets stock fall below zero, on any day.
 */
final class StockWriter implements StockRecorder
{
    public function __construct(private readonly LowStockNotifier $lowStock) {}

    public function receive(User $actor, Model $source, StockReceipt $receipt): void
    {
        $this->write($actor, $source, $receipt->reference, $receipt->project->id, $receipt->receivedOn, array_map(fn (StockReceiptLine $line): StockChange => new StockChange(
            warehouseId: $receipt->warehouseId,
            itemId: $line->itemId,
            type: MovementType::Receipt,
            quantity: BigDecimal::of($line->quantity),
            value: BigDecimal::of($line->value),
            vendorId: $receipt->vendorId,
        ), $receipt->lines));
    }

    /**
     * Goods return at the cost at which they moved, dated today: what happened before stays as it was.
     */
    public function reverse(User $actor, Model $source): void
    {
        $movements = StockMovement::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->where('type', '!=', MovementType::Reversal)
            ->oldest('id')
            ->get();

        foreach ($movements->groupBy('reference_number') as $reference => $group) {
            $this->write($actor, $source, (string) $reference, $group[0]->project_id, today(), array_values($group->map(fn (StockMovement $movement): StockChange => new StockChange(
                warehouseId: $movement->warehouse_id,
                itemId: $movement->item_id,
                type: MovementType::Reversal,
                quantity: BigDecimal::of($movement->quantity_out)->minus($movement->quantity_in),
                value: BigDecimal::of($movement->value),
                description: "Batal: {$movement->type->label()}",
                vendorId: $movement->vendor_id,
                reversesId: $movement->id,
            ))->all()));
        }
    }

    /**
     * Lock the balances of warehouses and items, always in the same order, so that two people who
     * move the same goods wait for each other instead of blocking each other. Lock everything a
     * transaction is going to move at once, before it takes a document number.
     *
     * @param  list<array{int, int}>  $pairs  warehouse and item
     * @return Collection<string, StockBalance> keyed by "warehouse-item"
     */
    public function lock(array $pairs): Collection
    {
        $ids = $this->balanceIds($pairs);
        $missing = array_values(array_filter($pairs, fn (array $pair): bool => ! isset($ids["{$pair[0]}-{$pair[1]}"])));

        if ($missing !== []) {
            sort($missing);

            foreach ($missing as [$warehouseId, $itemId]) {
                StockBalance::query()->upsert(['warehouse_id' => $warehouseId, 'item_id' => $itemId], ['warehouse_id', 'item_id'], ['updated_at']);
            }

            $ids = $this->balanceIds($pairs);
        }

        asort($ids);
        // One row at a time. For several rows the database chooses the order, and may wait for rows of others on its way.
        $balances = new Collection(array_map(fn (int $id): StockBalance => StockBalance::query()->lockForUpdate()->findOrFail($id), $ids));

        return $balances->load('item.unit', 'warehouse');
    }

    /**
     * @param  list<array{int, int}>  $pairs  warehouse and item
     * @return array<string, int> keyed by "warehouse-item", without the balances that do not exist yet
     */
    private function balanceIds(array $pairs): array
    {
        return StockBalance::query()
            ->whereIn('warehouse_id', array_unique(array_column($pairs, 0)))
            ->whereIn('item_id', array_unique(array_column($pairs, 1)))
            ->get(['id', 'warehouse_id', 'item_id'])
            ->mapWithKeys(fn (StockBalance $balance): array => ["{$balance->warehouse_id}-{$balance->item_id}" => $balance->id])
            ->intersectByKeys(array_flip(array_map(fn (array $pair): string => "{$pair[0]}-{$pair[1]}", $pairs)))
            ->all();
    }

    /**
     * @param  list<StockChange>  $changes
     * @return list<StockMovement> in the order of the changes
     */
    public function write(User $actor, Model $source, string $reference, int $projectId, DateTimeInterface $on, array $changes): array
    {
        $changes = array_values(array_filter($changes, fn (StockChange $change): bool => ! $change->quantity->isZero()));

        if ($changes === []) {
            return [];
        }

        $balances = $this->lock(array_map(fn (StockChange $change): array => [$change->warehouseId, $change->itemId], $changes));
        $wasLow = $balances->map(fn (StockBalance $balance): bool => $balance->isLow());
        $movements = [];
        $leaving = [];

        foreach ($changes as $change) {
            $key = "{$change->warehouseId}-{$change->itemId}";
            $balance = $balances[$key];
            $quantity = $change->quantity->abs();
            $isLeaving = $change->quantity->isNegative();

            if ($isLeaving && $quantity->isGreaterThan($balance->quantity)) {
                throw new BusinessRuleViolation("Stok {$balance->item->name} di {$balance->warehouse->name} tinggal ".self::amount($balance, $balance->quantity).', kurang dari '.self::amount($balance, $quantity).'.');
            }

            $value = $isLeaving ? $this->leavingValue($balance, $quantity, $change->value) : ($change->value ?? BigDecimal::zero());
            $movements[] = StockMovement::query()->create([
                'warehouse_id' => $change->warehouseId,
                'item_id' => $change->itemId,
                'project_id' => $projectId,
                'type' => $change->type,
                'quantity_in' => $isLeaving ? '0' : (string) $quantity,
                'quantity_out' => $isLeaving ? (string) $quantity : '0',
                'unit_cost' => (string) $value->dividedBy($quantity, 4, RoundingMode::HalfUp),
                'value' => (string) $value,
                'occurred_on' => $on,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'reference_number' => $reference,
                'vendor_id' => $change->vendorId,
                'description' => $change->description,
                'reverses_id' => $change->reversesId,
                'created_by' => $actor->id,
            ]);

            $balance->forceFill([
                'quantity' => (string) BigDecimal::of($balance->quantity)->plus($change->quantity),
                'value' => (string) BigDecimal::of($balance->value)->plus($isLeaving ? $value->negated() : $value),
            ])->save();

            if ($isLeaving) {
                $leaving[$key] = $balance;
            }
        }

        foreach ($leaving as $key => $balance) {
            $this->ensureNeverNegative($balance, $on);

            if (! $wasLow[$key] && $balance->isLow()) {
                $this->lowStock->notify($balance);
            }
        }

        return $movements;
    }

    /**
     * Goods whose cost is known leave with that cost, but never with more than what the stock is worth.
     */
    private function leavingValue(StockBalance $balance, BigDecimal $quantity, ?BigDecimal $known): BigDecimal
    {
        $onHand = BigDecimal::of($balance->value);

        return $known === null || $quantity->isEqualTo($balance->quantity)
            ? $balance->valueOf($quantity)
            : BigDecimal::min($known, $onHand);
    }

    /**
     * A transaction with an earlier date may take goods that had not arrived yet on that day.
     */
    private function ensureNeverNegative(StockBalance $balance, DateTimeInterface $from): void
    {
        $changes = DB::table('stock_movements')
            ->where('warehouse_id', $balance->warehouse_id)
            ->where('item_id', $balance->item_id)
            ->groupBy('occurred_on')
            ->orderBy('occurred_on')
            ->selectRaw('occurred_on, SUM(quantity_in - quantity_out) as change_of_day')
            ->get();
        $stock = BigDecimal::zero();

        foreach ($changes as $day) {
            $stock = $stock->plus(BigDecimal::of((string) $day->change_of_day)->toScale(4, RoundingMode::HalfUp));
            $date = Carbon::parse($day->occurred_on);

            if ($stock->isNegative() && $date->gte(Carbon::parse($from)->startOfDay())) {
                throw new BusinessRuleViolation("Pada {$date->translatedFormat('j M Y')} stok {$balance->item->name} di {$balance->warehouse->name} belum cukup, kurang ".self::amount($balance, $stock->abs()).'. Periksa lagi tanggal dan jumlahnya.');
            }
        }
    }

    private static function amount(StockBalance $balance, BigDecimal|string $quantity): string
    {
        return IndonesianNumber::format($quantity)." {$balance->item->unit->symbol}";
    }
}
