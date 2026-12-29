<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Access\AccessControl;
use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\ReferencePrices;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\StockDocumentItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Queries\WarehouseAccess;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records opening stock, goods that leave, a transfer, or a stock count. Everything takes effect at
 * once, except a count that differs from the book: that waits for approval.
 */
final class RecordStockDocument
{
    /** Well inside the columns of the database. */
    private const LARGEST_QUANTITY = '99999999999';

    public function __construct(
        private readonly AccessControl $access,
        private readonly WarehouseAccess $warehouses,
        private readonly WarehouseDirectory $directory,
        private readonly DocumentNumberer $numberer,
        private readonly ReferencePrices $prices,
        private readonly StockWriter $stock,
        private readonly PostStockDocument $post,
        private readonly SubmitForApproval $submit,
    ) {}

    /**
     * @param  array{warehouse_id: ?int, destination_warehouse_id: ?int, occurred_on: string, work_area: ?string, received_by: ?string, reason: ?string}  $data
     * @param  non-empty-list<array{item_id: int, unit_id: int, quantity: string, unit_price?: ?string, notes: ?string}>  $lines  the price is for one entered unit, only for opening stock
     */
    public function handle(User $actor, Project $project, StockDocumentType $type, array $data, array $lines): StockDocument
    {
        if ($type === StockDocumentType::Return || ! $this->access->allows($actor, 'inventory.manage', $project)) {
            throw new AuthorizationException;
        }

        if (! $type->isAllowedAfterProject() && ! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan. Barang yang tersisa hanya bisa dipindahkan atau dicocokkan.');
        }

        return DB::transaction(function () use ($actor, $project, $type, $data, $lines): StockDocument {
            $on = $type === StockDocumentType::Adjustment ? today() : Carbon::parse($data['occurred_on']);
            $warehouse = $this->warehouse($actor, $project, $data['warehouse_id']);
            $destination = $type === StockDocumentType::Transfer ? $this->destination($actor, $warehouse, $data['destination_warehouse_id']) : null;
            $rows = $this->rows($lines);
            $itemIds = array_column($rows, 'item_id');
            $warehouseIds = array_filter([$warehouse->id, $destination?->id]);
            $balances = $this->stock->lock(Arr::crossJoin($warehouseIds, $itemIds));

            if ($type === StockDocumentType::Opening) {
                $this->ensureUntouched($warehouse, $itemIds);
                $rows = $this->withOpeningCost($actor, $project, $on, $rows);
            }

            if ($type === StockDocumentType::Adjustment) {
                $this->ensureNotBeingCounted($warehouse, $itemIds);
                $rows = $this->withExpected($project, $on, $rows, $balances, $warehouse);
            }

            $document = StockDocument::query()->create([
                'number' => $this->numberer->next($type->numberCode(), $project, $on),
                'type' => $type,
                'project_id' => $project->id,
                'warehouse_id' => $warehouse->id,
                'destination_warehouse_id' => $destination?->id,
                'occurred_on' => $on,
                'work_area' => $data['work_area'],
                'received_by' => $data['received_by'],
                'reason' => $data['reason'],
                'status' => StockDocumentStatus::Pending,
                'created_by' => $actor->id,
            ]);
            $document->items()->createMany($rows);

            if ($type === StockDocumentType::Adjustment && $document->items->contains(fn (StockDocumentItem $line): bool => ! $line->difference()->isZero())) {
                $this->submit->handle($actor, $document);
            } else {
                $this->post->handle($document);
            }

            return $document;
        }, attempts: 5);
    }

    private function warehouse(User $actor, Project $project, ?int $warehouseId): Warehouse
    {
        $id = $this->directory->resolve($actor, $project, $warehouseId);

        return Warehouse::query()->findOrFail($id);
    }

    private function destination(User $actor, Warehouse $source, ?int $warehouseId): Warehouse
    {
        $destination = $this->warehouses->destinations($actor)->find($warehouseId);

        if ($destination === null || $destination->id === $source->id) {
            throw new BusinessRuleViolation('Pilih gudang tujuan yang berbeda dengan gudang asal.');
        }

        return $destination;
    }

    /**
     * @param  non-empty-list<array{item_id: int, unit_id: int, quantity: string, unit_price?: ?string, notes: ?string}>  $lines
     * @return non-empty-list<array{item_id: int, unit_id: int, unit_factor: string, quantity: string, base_quantity: string, unit_cost: ?string, notes: ?string}>
     */
    private function rows(array $lines): array
    {
        $items = Item::query()->whereKey(array_column($lines, 'item_id'))->with('conversions')->get()->keyBy('id');

        return array_map(function (array $line) use ($items): array {
            $item = $items->get($line['item_id']) ?? throw new BusinessRuleViolation('Salah satu barang sudah tidak ada di katalog. Muat ulang halaman ini.');

            if ($item->tracking !== ItemTracking::Quantity) {
                throw new BusinessRuleViolation("{$item->name} dicatat satu per satu, jadi tidak masuk stok gudang.");
            }

            $factor = $item->factorOf($line['unit_id']) ?? throw new BusinessRuleViolation("{$item->name} tidak memiliki satuan itu. Pilih satuan yang lain.");
            $quantity = BigDecimal::of($line['quantity'])->multipliedBy($factor)->toScale(4, RoundingMode::HalfUp);

            if ($quantity->isGreaterThan(self::LARGEST_QUANTITY)) {
                throw new BusinessRuleViolation("Jumlah {$item->name} terlalu besar. Periksa lagi jumlah dan satuannya.");
            }

            $price = $line['unit_price'] ?? null;

            return [
                'item_id' => $item->id,
                'unit_id' => $line['unit_id'],
                'unit_factor' => $factor,
                'quantity' => $line['quantity'],
                'base_quantity' => (string) $quantity,
                'unit_cost' => $price === null ? null : (string) BigDecimal::of($price)->dividedBy($factor, 4, RoundingMode::HalfUp),
                'notes' => $line['notes'],
            ];
        }, $lines);
    }

    /**
     * Opening stock is what lay in the warehouse before the book began. Later changes have other causes.
     *
     * @param  list<int>  $itemIds
     */
    private function ensureUntouched(Warehouse $warehouse, array $itemIds): void
    {
        $moved = StockMovement::query()->where('warehouse_id', $warehouse->id)->whereIn('item_id', $itemIds)->with('item')->first();

        if ($moved !== null) {
            throw new BusinessRuleViolation("{$moved->item->name} sudah punya catatan di {$warehouse->name}. Pakai Cocokkan stok bila jumlahnya berbeda.");
        }
    }

    /**
     * Someone who may not see prices uses the reference price of the catalog without noticing.
     *
     * @param  non-empty-list<array{item_id: int, unit_id: int, unit_factor: string, quantity: string, base_quantity: string, unit_cost: ?string, notes: ?string}>  $rows
     * @return non-empty-list<array{item_id: int, unit_id: int, unit_factor: string, quantity: string, base_quantity: string, unit_cost: ?string, notes: ?string}>
     */
    private function withOpeningCost(User $actor, Project $project, Carbon $on, array $rows): array
    {
        $canSetPrice = $this->access->allows($actor, 'internal-prices.view', $project);
        $references = $this->prices->for(array_column($rows, 'item_id'), $project, $on);

        return array_map(function (array $row) use ($canSetPrice, $references): array {
            $cost = ($canSetPrice ? $row['unit_cost'] : null) ?? $references[$row['item_id']] ?? null;

            if ($cost === null) {
                $name = Item::query()->whereKey($row['item_id'])->value('name');

                throw new BusinessRuleViolation("{$name} belum punya harga acuan pada tanggal itu, jadi nilai stoknya tidak bisa dihitung. Isi dulu harganya di Katalog barang.");
            }

            return [...$row, 'unit_cost' => $cost];
        }, $rows);
    }

    /**
     * Two counts of the same goods would correct the same difference twice.
     *
     * @param  list<int>  $itemIds
     */
    private function ensureNotBeingCounted(Warehouse $warehouse, array $itemIds): void
    {
        $line = StockDocumentItem::query()
            ->whereIn('item_id', $itemIds)
            ->whereHas('document', fn ($query) => $query
                ->where('warehouse_id', $warehouse->id)
                ->where('type', StockDocumentType::Adjustment)
                ->where('status', StockDocumentStatus::Pending))
            ->with('item', 'document')
            ->first();

        if ($line !== null) {
            throw new BusinessRuleViolation("{$line->item->name} masih menunggu persetujuan di {$line->document->number}. Selesaikan dulu yang itu.");
        }
    }

    /**
     * @param  non-empty-list<array{item_id: int, unit_id: int, unit_factor: string, quantity: string, base_quantity: string, unit_cost: ?string, notes: ?string}>  $rows
     * @param  Collection<string, StockBalance>  $balances
     * @return non-empty-list<array{item_id: int, unit_id: int, unit_factor: string, quantity: string, base_quantity: string, unit_cost: ?string, notes: ?string, expected_quantity: string}>
     */
    private function withExpected(Project $project, Carbon $on, array $rows, Collection $balances, Warehouse $warehouse): array
    {
        $references = $this->prices->for(array_column($rows, 'item_id'), $project, $on);

        return array_map(fn (array $row): array => [
            ...$row,
            'unit_cost' => $references[$row['item_id']] ?? null,
            'expected_quantity' => $balances["{$warehouse->id}-{$row['item_id']}"]->quantity,
        ], $rows);
    }
}
