<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Procurement\Contracts\PurchaseTotals;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use App\Modules\Procurement\Contracts\TaxMode;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores a rental as a draft, or corrects one that has not been submitted or was rejected.
 */
final class SaveRental
{
    public const NUMBER_CODE = 'SEWA';

    /** Far above any real rental, and well inside the columns of the database. */
    private const LARGEST_TOTAL = '9999999999999';

    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly DocumentNumberer $numberer,
        private readonly Settings $settings,
        private readonly RequestFulfilment $requests,
        private readonly ChangeRental $change,
    ) {}

    /**
     * @param  array{vendor_id: int, starts_on: Carbon, ends_on: Carbon, delivery_address: ?string, terms: ?string, mobilization_cost: string, tax_mode: TaxMode}  $data
     * @param  non-empty-list<array{requisition_item_id: ?int, item_id: int, quantity: int, duration: string, rate: string, rate_basis: RateBasis, notes: ?string}>  $lines
     * @param  bool  $submit  also ask for approval; when that fails, nothing is stored
     */
    public function handle(User $actor, Project $project, ?EquipmentRental $rental, array $data, array $lines, bool $submit = false): EquipmentRental
    {
        $this->access->ensure($actor, EquipmentAccess::MANAGE_RENTALS, $project);
        $this->access->ensure($actor, EquipmentAccess::SEE_PRICES, $project);

        if ($data['ends_on']->lt($data['starts_on'])) {
            throw new BusinessRuleViolation('Tanggal selesai tidak bisa sebelum tanggal mulai.');
        }

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan, jadi tidak menerima sewa baru.');
        }

        return DB::transaction(function () use ($actor, $project, $rental, $data, $lines, $submit): EquipmentRental {
            if ($rental !== null) {
                $rental = EquipmentRental::query()->whereBelongsTo($project)->lockForUpdate()->findOrFail($rental->id);

                if (! $rental->status->isEditable()) {
                    throw new BusinessRuleViolation('Sewa ini sudah diajukan, jadi tidak bisa diubah. Tarik pengajuannya dulu.');
                }
            }

            if ($rental?->vendor_id !== $data['vendor_id'] && ! Vendor::query()->whereKey($data['vendor_id'])->where('is_active', true)->exists()) {
                throw new BusinessRuleViolation('Vendor ini tidak aktif. Pilih vendor lain.');
            }

            $rental ??= new EquipmentRental([
                'number' => $this->numberer->next(self::NUMBER_CODE, $project, today()),
                'project_id' => $project->id,
                'status' => RentalStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $this->write($rental, $data, $lines);

            $counts = [];

            foreach ($lines as $line) {
                if ($line['requisition_item_id'] !== null) {
                    $counts[$line['requisition_item_id']] = ($counts[$line['requisition_item_id']] ?? 0) + $line['quantity'];
                }
            }

            $this->requests->plan($rental, $project, $counts);

            if ($submit) {
                $this->change->submit($actor, $rental);
            }

            return $rental;
        }, attempts: 3);
    }

    /**
     * @param  array{vendor_id: int, starts_on: Carbon, ends_on: Carbon, delivery_address: ?string, terms: ?string, mobilization_cost: string, tax_mode: TaxMode}  $data
     * @param  non-empty-list<array{requisition_item_id: ?int, item_id: int, quantity: int, duration: string, rate: string, rate_basis: RateBasis, notes: ?string}>  $lines
     */
    private function write(EquipmentRental $rental, array $data, array $lines): void
    {
        $items = Item::query()->whereKey(array_column($lines, 'item_id'))->get()->keyBy('id');

        foreach ($lines as $line) {
            $item = $items->get($line['item_id']) ?? throw new BusinessRuleViolation('Salah satu alat sudah tidak ada di katalog. Muat ulang halaman ini.');

            if ($item->tracking !== ItemTracking::Unit) {
                throw new BusinessRuleViolation("{$item->name} dihitung menurut jumlah, jadi belum bisa disewa di sini.");
            }
        }

        $rate = (string) $this->settings->get('procurement.tax.rate', on: $data['starts_on']);
        $portion = (string) $this->settings->get('procurement.tax.portion', on: $data['starts_on']);
        $priced = array_map(fn (array $line): array => [
            'quantity' => (string) BigDecimal::of($line['duration'])->multipliedBy($line['quantity']),
            'unit_price' => $line['rate'],
            'discount_rate' => '0',
        ], [...$lines, ['quantity' => 1, 'duration' => '1', 'rate' => $data['mobilization_cost']]]);
        $totals = PurchaseTotals::calculate($priced, '0', $data['tax_mode'], $rate, $portion);

        if (BigDecimal::of($totals->grandTotal)->isGreaterThan(self::LARGEST_TOTAL)) {
            throw new BusinessRuleViolation('Nilai sewanya terlalu besar. Periksa lagi jumlah, lama, dan tarifnya.');
        }

        $rental->fill([
            ...$data,
            'tax_rate' => $rate,
            'tax_portion' => $portion,
            'subtotal' => $totals->subtotal,
            'tax_base' => $totals->taxBase,
            'tax_total' => $totals->taxTotal,
            'grand_total' => $totals->grandTotal,
        ])->save();

        $before = $this->describe($rental);
        $rental->items()->delete();

        foreach ($lines as $index => $line) {
            $rental->items()->create([...$line, 'line_total' => $totals->lineTotals[$index]]);
        }

        $after = $this->describe($rental);

        if (! $rental->wasRecentlyCreated && $before !== $after) {
            $rental->recordAudit('updated', ['lines' => $before], ['lines' => $after]);
        }
    }

    /**
     * @return list<string>
     */
    private function describe(EquipmentRental $rental): array
    {
        return array_values($rental->items()->with('item')->get()
            ->map(fn (EquipmentRentalItem $line): string => "{$line->item->name}: {$line->quantity} unit x ".IndonesianNumber::format($line->duration)." {$line->rate_basis->noun()} x ".IndonesianNumber::rupiah($line->rate))
            ->all());
    }
}
