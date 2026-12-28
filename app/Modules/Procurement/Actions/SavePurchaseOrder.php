<?php

namespace App\Modules\Procurement\Actions;

use App\Core\Access\AccessControl;
use App\Core\Catalog\Models\Vendor;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores an order to a vendor as a draft, or corrects one that has not been submitted or was rejected.
 */
final class SavePurchaseOrder
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly DocumentNumberer $numberer,
        private readonly WritePurchase $write,
        private readonly ChangePurchaseOrder $change,
    ) {}

    /**
     * @param  array{vendor_id: int, ordered_on: string, delivery_on: ?string, delivery_address: ?string, terms: ?string, tax_mode: TaxMode, discount_amount: string}  $data
     * @param  non-empty-list<array{requisition_item_id: int, unit_id: int, quantity: string, unit_price: string, discount_rate: string, notes: ?string}>  $lines
     * @param  bool  $submit  also ask for approval; when that fails, nothing is stored
     */
    public function handle(User $actor, Project $project, ?PurchaseOrder $order, array $data, array $lines, bool $submit = false): PurchaseOrder
    {
        if (! $this->access->allows($actor, 'procurement.orders.manage', $project) || ! $this->access->allows($actor, 'internal-prices.view', $project)) {
            throw new AuthorizationException;
        }

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan, jadi tidak menerima pembelian baru.');
        }

        return DB::transaction(function () use ($actor, $project, $order, $data, $lines, $submit): PurchaseOrder {
            if ($order !== null) {
                $order = PurchaseOrder::query()->whereBelongsTo($project)->lockForUpdate()->findOrFail($order->id);

                if (! $order->status->isEditable()) {
                    throw new BusinessRuleViolation('PO ini sudah diajukan, jadi tidak bisa diubah. Tarik pengajuannya dulu.');
                }
            }

            if ($order?->vendor_id !== $data['vendor_id'] && ! Vendor::query()->whereKey($data['vendor_id'])->where('is_active', true)->exists()) {
                throw new BusinessRuleViolation('Vendor ini tidak aktif. Pilih vendor lain.');
            }

            $order ??= new PurchaseOrder([
                'number' => $this->numberer->next(PurchaseOrderType::Order->numberCode(), $project, Carbon::parse($data['ordered_on'])),
                'type' => PurchaseOrderType::Order,
                'project_id' => $project->id,
                'status' => PurchaseOrderStatus::Draft,
                'created_by' => $actor->id,
            ]);

            $order = $this->write->handle($order, $project, $data, array_map(fn (array $line): array => [...$line, 'item_id' => null], $lines));

            if ($submit) {
                $this->change->submit($actor, $order);
            }

            return $order;
        }, attempts: 3);
    }
}
