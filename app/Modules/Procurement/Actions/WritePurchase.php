<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Modules\Procurement\Contracts\PurchaseTotals;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\Queries\RequisitionProgress;
use App\Modules\Procurement\RequisitionItemStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Writes the content of a purchase: its lines, amounts, and link to requests. Used by every way of
 * buying, inside the transaction and after the permission check of the caller.
 */
final class WritePurchase
{
    /** Far above any real purchase, and well inside the columns of the database. */
    private const LARGEST_TOTAL = '9999999999999';

    private const LARGEST_QUANTITY = '99999999999';

    public function __construct(
        private readonly Settings $settings,
        private readonly RequisitionProgress $progress,
        private readonly UpdateRequisitionProgress $updateProgress,
    ) {}

    /**
     * @param  array<string, mixed>&array{ordered_on: string, tax_mode: TaxMode, discount_amount: string}  $data
     * @param  non-empty-list<array{requisition_item_id: ?int, item_id: ?int, unit_id: int, quantity: string, unit_price: string, discount_rate: string, notes: ?string}>  $lines
     */
    public function handle(PurchaseOrder $order, Project $project, array $data, array $lines): PurchaseOrder
    {
        $previousRequests = $order->exists ? $this->requisitionIds($order) : [];
        $requested = $this->lockRequested($project, $lines, $previousRequests, $order->id);
        $items = Item::query()
            ->whereKey([...array_filter(array_column($lines, 'item_id')), ...$requested->pluck('item_id')])
            ->with('conversions', 'unit')
            ->get()
            ->keyBy('id');
        $rows = array_map(fn (array $line): array => $this->row($line, $requested, $items), $lines);
        $this->ensureWithinApproval($rows, $requested, $order->id);

        $orderedOn = Carbon::parse($data['ordered_on']);
        $rate = (string) $this->settings->get('procurement.tax.rate', on: $orderedOn);
        $portion = (string) $this->settings->get('procurement.tax.portion', on: $orderedOn);
        $totals = PurchaseTotals::calculate($rows, $data['discount_amount'], $data['tax_mode'], $rate, $portion);

        if (BigDecimal::of($totals->grandTotal)->isNegative()) {
            throw new BusinessRuleViolation('Potongan harga lebih besar daripada jumlah belanjanya.');
        }

        if (BigDecimal::of($totals->subtotal)->isGreaterThan(self::LARGEST_TOTAL)) {
            throw new BusinessRuleViolation('Jumlah belanjanya terlalu besar. Periksa lagi jumlah barang dan harganya.');
        }

        $order->fill([
            ...$data,
            'tax_rate' => $rate,
            'tax_portion' => $portion,
            'subtotal' => $totals->subtotal,
            'discount_total' => $totals->discountTotal,
            'tax_base' => $totals->taxBase,
            'tax_total' => $totals->taxTotal,
            'grand_total' => $totals->grandTotal,
        ])->save();

        $before = $this->describe($order);
        $order->items()->delete();

        foreach ($rows as $index => $row) {
            $order->items()->create([...$row, 'line_total' => $totals->lineTotals[$index]]);
        }

        $after = $this->describe($order);

        if (! $order->wasRecentlyCreated && $before !== $after) {
            $order->recordAudit('updated', ['lines' => $before], ['lines' => $after]);
        }

        $this->updateProgress->handle([...$previousRequests, ...$requested->pluck('requisition_id')]);

        return $order;
    }

    /**
     * Two people who order for the same request wait for each other here.
     *
     * @param  non-empty-list<array{requisition_item_id: ?int}>  $lines
     * @param  list<int>  $previousRequests
     * @return Collection<int, RequisitionItem>
     */
    private function lockRequested(Project $project, array $lines, array $previousRequests, ?int $orderId): Collection
    {
        $lineIds = array_filter(array_column($lines, 'requisition_item_id'));
        $requisitionIds = RequisitionItem::query()->whereKey($lineIds)->pluck('requisition_id');
        Requisition::query()->whereKey([...$requisitionIds, ...$previousRequests])->orderBy('id')->lockForUpdate()->get();

        $requested = RequisitionItem::query()
            ->whereKey($lineIds)
            ->whereHas('requisition', fn ($query) => $query->whereBelongsTo($project))
            ->with('requisition', 'item', 'unit')
            ->get()
            ->keyBy('id');

        foreach ($lineIds as $id) {
            $line = $requested->get($id);
            $wasOrderedHere = $orderId !== null && $line?->orderItems()->where('purchase_order_id', $orderId)->exists();

            if ($line === null || (! $wasOrderedHere && (! $line->requisition->status->isPurchasable() || $line->status !== RequisitionItemStatus::Open))) {
                throw new BusinessRuleViolation('Salah satu barang sudah lengkap, ditutup, atau permintaannya dibatalkan. Muat ulang halaman ini.');
            }
        }

        return $requested;
    }

    /**
     * @param  array{requisition_item_id: ?int, item_id: ?int, unit_id: int, quantity: string, unit_price: string, discount_rate: string, notes: ?string}  $line
     * @param  Collection<int, RequisitionItem>  $requested
     * @param  Collection<int, Item>  $items
     * @return array{requisition_item_id: ?int, item_id: int, unit_id: int, unit_factor: string, quantity: string, base_quantity: string, unit_price: string, discount_rate: string, notes: ?string}
     */
    private function row(array $line, Collection $requested, Collection $items): array
    {
        $itemId = $line['requisition_item_id'] === null ? $line['item_id'] : $requested[$line['requisition_item_id']]->item_id;
        $item = $items->get($itemId) ?? throw new BusinessRuleViolation('Salah satu barang sudah tidak ada di katalog. Muat ulang halaman ini.');
        $factor = $item->factorOf($line['unit_id']) ?? throw new BusinessRuleViolation("{$item->name} tidak memiliki satuan itu. Pilih satuan yang lain.");

        $baseQuantity = BigDecimal::of($line['quantity'])->multipliedBy($factor)->toScale(4, RoundingMode::HalfUp);

        if ($baseQuantity->isGreaterThan(self::LARGEST_QUANTITY)) {
            throw new BusinessRuleViolation("Jumlah {$item->name} terlalu besar. Periksa lagi jumlah dan satuannya.");
        }

        return [
            ...$line,
            'item_id' => $item->id,
            'unit_factor' => $factor,
            'base_quantity' => (string) $baseQuantity,
        ];
    }

    /**
     * @param  list<array{requisition_item_id: ?int, base_quantity: string}>  $rows
     * @param  Collection<int, RequisitionItem>  $requested
     */
    private function ensureWithinApproval(array $rows, Collection $requested, ?int $orderId): void
    {
        $progress = $this->progress->of($requested, $orderId);

        foreach ($requested as $line) {
            $wanted = BigDecimal::sum(BigDecimal::zero(), ...array_column(
                array_filter($rows, fn (array $row): bool => $row['requisition_item_id'] === $line->id),
                'base_quantity',
            ));
            $remaining = $progress[$line->id]->remaining();

            if ($wanted->isGreaterThan($remaining)) {
                throw new BusinessRuleViolation("{$line->item->name} tinggal boleh dibeli {$line->inRequestedUnit($remaining)}, sesuai jumlah yang disetujui di {$line->requisition->number}.");
            }
        }
    }

    /**
     * @return list<int>
     */
    private function requisitionIds(PurchaseOrder $order): array
    {
        return $order->items()->whereNotNull('requisition_item_id')->with('requisitionItem')->get()
            ->map(fn (PurchaseOrderItem $item): int => (int) $item->requisitionItem?->requisition_id)
            ->unique()->values()->all();
    }

    /**
     * @return list<string>
     */
    private function describe(PurchaseOrder $order): array
    {
        return array_values($order->items()->with('item', 'unit')->get()
            ->map(fn (PurchaseOrderItem $line): string => "{$line->item->name}: ".IndonesianNumber::format($line->quantity)." {$line->unit->symbol} x ".IndonesianNumber::rupiah($line->unit_price))
            ->all());
    }
}
