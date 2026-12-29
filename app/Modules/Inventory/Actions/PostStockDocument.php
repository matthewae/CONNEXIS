<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Costing\Models\CostEntry;
use App\Modules\Inventory\Contracts\MovementType;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\StockDocumentItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\StockChange;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Lets a stock document take effect: it moves the goods and records what they cost the project.
 * Call it inside a transaction.
 */
final class PostStockDocument
{
    /** Costs of all stock are material costs, also of tools that are counted by quantity. */
    public const COST_MODULE = 'material';

    public function __construct(
        private readonly StockWriter $stock,
        private readonly CostRecorder $costs,
    ) {}

    public function handle(StockDocument $document): void
    {
        $document->loadMissing('items.item', 'warehouse', 'destination', 'project', 'author', 'issue');

        match ($document->type) {
            StockDocumentType::Opening => $this->open($document),
            StockDocumentType::Issue => $this->issue($document),
            StockDocumentType::Return => $this->takeBack($document),
            StockDocumentType::Transfer => $this->transfer($document),
            StockDocumentType::Adjustment => $this->adjust($document),
        };

        $document->update(['status' => StockDocumentStatus::Recorded]);
    }

    private function open(StockDocument $document): void
    {
        $this->move($document, $document->warehouse_id, MovementType::Opening, fn (StockDocumentItem $line): array => [
            $quantity = BigDecimal::of($line->base_quantity),
            $quantity->multipliedBy($line->unit_cost ?? '0')->toScale(2, RoundingMode::HalfUp),
        ]);
    }

    private function issue(StockDocument $document): void
    {
        $movements = $this->move($document, $document->warehouse_id, MovementType::Issue, fn (StockDocumentItem $line): array => [
            BigDecimal::of($line->base_quantity)->negated(), null,
        ], $document->work_area);

        $this->recordCosts($document, $movements, isChargeable: true);
    }

    /**
     * Goods come back at the cost at which they left, and the project pays that much less.
     */
    private function takeBack(StockDocument $document): void
    {
        $issued = StockMovement::query()
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->issue_id)
            ->where('type', MovementType::Issue)
            ->get()
            ->keyBy('item_id');
        $returned = StockDocumentItem::query()
            ->whereHas('document', fn ($query) => $query
                ->where('issue_id', $document->issue_id)
                ->where('status', StockDocumentStatus::Recorded)
                ->whereKeyNot($document->id))
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(base_quantity) as quantity')
            ->toBase()
            ->pluck('quantity', 'item_id');

        $movements = $this->move($document, $document->warehouse_id, MovementType::Return, function (StockDocumentItem $line) use ($issued, $returned): array {
            $quantity = BigDecimal::of($line->base_quantity);
            $before = BigDecimal::of((string) ($returned[$line->item_id] ?? 0))->toScale(4, RoundingMode::HalfUp);
            $movement = $issued[$line->item_id];
            $worth = fn (BigDecimal $part): BigDecimal => $part->multipliedBy($movement->value)->dividedBy($movement->quantity_out, 2, RoundingMode::HalfUp);

            return [$quantity, $worth($before->plus($quantity))->minus($worth($before))];
        }, "Kembali dari {$document->issue?->number}");

        $this->recordCosts($document, $movements, isChargeable: true, reverses: CostEntry::query()
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->issue_id)
            ->whereNull('reverses_id')
            ->pluck('id', 'item_id')
            ->all());
    }

    private function transfer(StockDocument $document): void
    {
        $destinationId = (int) $document->destination_warehouse_id;
        $this->stock->lock($document->items->flatMap(fn (StockDocumentItem $line): array => [
            [$document->warehouse_id, $line->item_id],
            [$destinationId, $line->item_id],
        ])->values()->all());

        $values = [];

        foreach ($this->move($document, $document->warehouse_id, MovementType::TransferOut, fn (StockDocumentItem $line): array => [
            BigDecimal::of($line->base_quantity)->negated(), null,
        ], "Ke {$document->destination?->label()}") as $movement) {
            $values[$movement->item_id] = BigDecimal::of($movement->value);
        }

        $this->move($document, $destinationId, MovementType::TransferIn, fn (StockDocumentItem $line): array => [
            BigDecimal::of($line->base_quantity), $values[$line->item_id],
        ], "Dari {$document->warehouse->label()}");
    }

    /**
     * Lost goods are a cost that the company carries itself. A client is never charged for them.
     */
    private function adjust(StockDocument $document): void
    {
        $balances = $this->stock->lock($document->items->map(fn (StockDocumentItem $line): array => [$document->warehouse_id, $line->item_id])->values()->all());

        $movements = $this->move($document, $document->warehouse_id, MovementType::Adjustment, function (StockDocumentItem $line) use ($balances, $document): array {
            $difference = $line->difference();
            $balance = $balances["{$document->warehouse_id}-{$line->item_id}"];

            if ($difference->isNegative()) {
                return [$difference, null];
            }

            $unitCost = BigDecimal::of($balance->quantity)->isPositive()
                ? BigDecimal::of($balance->value)->dividedBy($balance->quantity, 8, RoundingMode::HalfUp)
                : BigDecimal::of($line->unit_cost ?? '0');

            return [$difference, $difference->multipliedBy($unitCost)->toScale(2, RoundingMode::HalfUp)];
        }, $document->reason);

        if (! $document->warehouse->isCentral()) {
            $this->recordCosts($document, $movements, isChargeable: false);
        }
    }

    /**
     * @param  callable(StockDocumentItem): array{BigDecimal, ?BigDecimal}  $change  signed quantity and value of a line
     * @return list<StockMovement>
     */
    private function move(StockDocument $document, int $warehouseId, MovementType $type, callable $change, ?string $description = null): array
    {
        return $this->stock->write($document->author, $document, $document->number, $document->project_id, $document->occurred_on, array_values($document->items->map(function (StockDocumentItem $line) use ($warehouseId, $type, $change, $description): StockChange {
            [$quantity, $value] = $change($line);

            return new StockChange($warehouseId, $line->item_id, $type, $quantity, $value, $description);
        })->all()));
    }

    /**
     * @param  list<StockMovement>  $movements
     * @param  array<int, int>  $reverses  cost entry that is taken back, per item
     */
    private function recordCosts(StockDocument $document, array $movements, bool $isChargeable, array $reverses = []): void
    {
        $names = $document->items->pluck('item.name', 'item_id');

        $this->costs->record($document->author, $document->project, self::COST_MODULE, $document, $document->occurred_on, array_map(fn (StockMovement $movement): CostLine => new CostLine(
            description: (string) $names[$movement->item_id],
            quantity: (string) BigDecimal::of($movement->quantity_out)->minus($movement->quantity_in),
            totalCost: (string) (BigDecimal::of($movement->quantity_in)->isPositive() ? BigDecimal::of($movement->value)->negated() : BigDecimal::of($movement->value)),
            itemId: $movement->item_id,
            isChargeable: $isChargeable,
            reversesId: $reverses[$movement->item_id] ?? null,
        ), $movements));
    }
}
