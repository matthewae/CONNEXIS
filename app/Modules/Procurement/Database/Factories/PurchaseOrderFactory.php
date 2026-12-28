<?php

namespace App\Modules\Procurement\Database\Factories;

use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->bothify('###/PO/??????/I/2026'),
            'type' => PurchaseOrderType::Order,
            'project_id' => Project::factory(),
            'vendor_id' => Vendor::factory(),
            'ordered_on' => today(),
            'subtotal' => '0',
            'discount_amount' => '0',
            'discount_total' => '0',
            'tax_mode' => TaxMode::None,
            'tax_rate' => '12',
            'tax_portion' => '11/12',
            'tax_base' => '0',
            'tax_total' => '0',
            'grand_total' => '0',
            'status' => PurchaseOrderStatus::Draft,
            'created_by' => User::factory(),
        ];
    }

    /**
     * Order part of a requested item, in the unit of the request.
     */
    public function withLine(RequisitionItem $requested, string $quantity, string $unitPrice = '1000'): static
    {
        return $this->afterCreating(function (PurchaseOrder $order) use ($requested, $quantity, $unitPrice): void {
            $total = BigDecimal::of($quantity)->multipliedBy($unitPrice);
            $order->items()->create([
                'requisition_item_id' => $requested->id,
                'item_id' => $requested->item_id,
                'unit_id' => $requested->unit_id,
                'unit_factor' => $requested->unit_factor,
                'quantity' => $quantity,
                'base_quantity' => (string) BigDecimal::of($quantity)->multipliedBy($requested->unit_factor),
                'unit_price' => $unitPrice,
                'discount_rate' => '0',
                'line_total' => (string) $total,
            ]);
            $order->update([
                'subtotal' => (string) $total->plus($order->subtotal),
                'grand_total' => (string) $total->plus($order->grand_total),
            ]);
        });
    }

    public function status(PurchaseOrderStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
