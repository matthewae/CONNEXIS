<?php

namespace Tests\Feature\Procurement;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Actions\ChangeSetting;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Procurement\Actions\ChangePurchaseOrder;
use App\Modules\Procurement\Actions\SavePurchaseOrder;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Livewire\OrderForm;
use App\Modules\Procurement\Livewire\OrderIndex;
use App\Modules\Procurement\Livewire\OrderShow;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    private Project $project;

    private User $officer;

    private User $manager;

    private User $finance;

    private Vendor $vendor;

    private Requisition $requisition;

    private RequisitionItem $requested;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->officer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);
        $this->vendor = Vendor::factory()->create();
        $this->requisition = Requisition::factory()->for($this->project)->approved()
            ->withItem(Item::factory()->create(['name' => 'Semen Portland']), '100')->create();
        $this->requested = $this->requisition->items()->firstOrFail();
    }

    private function order(string $quantity, ?PurchaseOrder $order = null, ?int $unitId = null, ?User $user = null, ?string $orderedOn = null): PurchaseOrder
    {
        return app(SavePurchaseOrder::class)->handle($user ?? $this->officer, $this->project, $order, [
            'vendor_id' => $this->vendor->id,
            'ordered_on' => $orderedOn ?? today()->toDateString(), 'delivery_on' => null, 'delivery_address' => null, 'terms' => null,
            'tax_mode' => TaxMode::Exclusive, 'discount_amount' => '0',
        ], [[
            'requisition_item_id' => $this->requested->id, 'unit_id' => $unitId ?? $this->requested->unit_id,
            'quantity' => $quantity, 'unit_price' => '65000', 'discount_rate' => '0', 'notes' => null,
        ]]);
    }

    private function approve(PurchaseOrder $order): PurchaseOrder
    {
        app(ChangePurchaseOrder::class)->submit($this->officer, $order);
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $order)->latest('id')->firstOrFail();
        app(DecideApproval::class)->approve($this->manager, $request->id, 1);
        app(DecideApproval::class)->approve($this->finance, $request->id, 2);

        return $order->refresh();
    }

    public function test_an_order_is_started_from_a_request_with_the_open_quantity_and_the_reference_price(): void
    {
        ItemPrice::query()->create(['item_id' => $this->requested->item_id, 'price' => '64000', 'effective_from' => today()->subMonth()]);
        ItemPrice::query()->create(['item_id' => $this->requested->item_id, 'price' => '62500', 'effective_from' => today()->subMonth(), 'project_id' => $this->project->id]);
        PurchaseOrder::factory()->for($this->project)->withLine($this->requested, '30')->create();

        Livewire::actingAs($this->officer)
            ->withQueryParams(['permintaan' => $this->requisition->id])
            ->test(OrderForm::class, ['project' => $this->project])
            ->assertSet('lines.0.requisition_item_id', (string) $this->requested->id)
            ->assertSet('lines.0.quantity', '70')
            ->assertSet('lines.0.unit_price', '62.500')
            ->set('vendor_id', (string) $this->vendor->id)
            ->set('tax_mode', TaxMode::Exclusive->value)
            ->set('discount_amount', '75.000')
            ->call('save', true)
            ->assertHasNoErrors()
            ->assertRedirect();

        $order = PurchaseOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(PurchaseOrderStatus::Pending, $order->status);
        $this->assertStringContainsString('/PO/', $order->number);
        // (70 x 62.500 - 75.000) + PPN 12% x 11/12
        $this->assertSame(['4375000.00', '75000.00', '473000.00', '4773000.00'], [$order->subtotal, $order->discount_total, $order->tax_total, $order->grand_total]);
    }

    public function test_orders_together_never_exceed_the_approved_quantity(): void
    {
        $first = $this->order('60');
        $this->order('40');
        $this->assertSame(RequisitionStatus::Purchasing, $this->requisition->refresh()->status);

        try {
            $this->order('0.0001');
            $this->fail('The approved quantity is already used.');
        } catch (BusinessRuleViolation $exception) {
            $this->assertStringContainsString('tinggal boleh dibeli 0', $exception->getMessage());
        }

        $this->order('55', $first);
        $this->order('5');
        $this->assertSame(3, PurchaseOrder::query()->count());
    }

    public function test_an_order_in_another_unit_counts_in_the_base_unit(): void
    {
        $pallet = Unit::factory()->create(['symbol' => 'palet']);
        $this->requested->item->conversions()->create(['unit_id' => $pallet->id, 'factor' => '40']);

        $this->assertSame('80.0000', $this->order('2', unitId: $pallet->id)->items()->firstOrFail()->base_quantity);

        $this->expectException(BusinessRuleViolation::class);
        $this->order('1', unitId: $pallet->id);
    }

    public function test_a_cancelled_order_gives_its_quantity_back(): void
    {
        $order = $this->order('100');
        app(ChangePurchaseOrder::class)->cancel($this->officer, $order, 'Pindah vendor');

        $this->assertSame([PurchaseOrderStatus::Cancelled, RequisitionStatus::Approved], [$order->refresh()->status, $this->requisition->refresh()->status]);
        $this->order('100');
    }

    public function test_a_closed_order_gives_back_only_what_never_arrived(): void
    {
        $order = $this->approve($this->order('100'));
        $order->items()->update(['received_quantity' => '30']);
        $order->update(['status' => PurchaseOrderStatus::PartiallyReceived]);

        app(ChangePurchaseOrder::class)->close($this->officer, $order, 'Stok vendor habis');

        $this->assertSame(PurchaseOrderStatus::Closed, $order->refresh()->status);
        $this->order('70');
        $this->expectException(BusinessRuleViolation::class);
        $this->order('1');
    }

    #[TestWith([RequisitionStatus::Pending])]
    #[TestWith([RequisitionStatus::Cancelled])]
    public function test_only_approved_requests_can_be_ordered(RequisitionStatus $status): void
    {
        $this->requisition->update(['status' => $status]);

        Livewire::actingAs($this->officer)->test(OrderForm::class, ['project' => $this->project])->assertSee('Tidak ada barang yang perlu dibeli');

        $this->expectException(BusinessRuleViolation::class);
        $this->order('10');
    }

    public function test_items_requested_by_another_project_cannot_be_ordered(): void
    {
        $this->requested = Requisition::factory()->approved()->withItem()->create()->items()->firstOrFail();

        $this->expectException(BusinessRuleViolation::class);
        $this->order('10');
    }

    public function test_an_order_needs_two_approvals_and_then_cannot_be_changed(): void
    {
        $order = $this->approve($this->order('10'));

        $this->assertSame(PurchaseOrderStatus::Approved, $order->status);
        $this->actingAs($this->officer)->get(route('procurement.orders.edit', [$this->project, $order]))->assertNotFound();
        $this->expectException(BusinessRuleViolation::class);
        $this->order('20', $order);
    }

    public function test_prices_stay_hidden_from_people_without_access_to_internal_prices(): void
    {
        $order = $this->approve($this->order('10'));
        $warehouse = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);

        Livewire::actingAs($warehouse)->test(OrderIndex::class, ['project' => $this->project])
            ->assertSee($order->number)->assertDontSeeText('Rp')->assertDontSee('Buat PO');
        Livewire::actingAs($warehouse)->test(OrderShow::class, ['project' => $this->project, 'order' => $order])
            ->assertSee('Semen Portland')->assertDontSeeText('Rp')->assertDontSee('65.000')->assertDontSee('Cetak PO');
        $this->actingAs($warehouse)->get(route('procurement.orders.pdf', [$this->project, $order]))->assertForbidden();
        $this->actingAs($warehouse)->get(route('procurement.orders.create', $this->project))->assertForbidden();
        $this->assertSame(['internal-prices.view'], AuditLog::query()->where('subject_type', 'purchase_order')->distinct()->pluck('visible_with')->all());
    }

    public function test_a_livewire_payload_never_carries_prices_to_people_who_may_not_see_them(): void
    {
        $order = $this->approve($this->order('10'));

        $page = $this->actingAs($this->memberOf($this->project, DefaultRole::WarehouseOfficer))->get(route('procurement.orders.show', [$this->project, $order]));

        $page->assertOk()->assertDontSee('unit_price')->assertDontSee('grand_total');
    }

    public function test_an_approved_order_is_printed_for_the_vendor(): void
    {
        $order = $this->order('10');
        $this->actingAs($this->officer)->get(route('procurement.orders.pdf', [$this->project, $order]))->assertNotFound();

        $response = $this->actingAs($this->officer)->get(route('procurement.orders.pdf', [$this->project, $this->approve($order)]));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_the_tax_rate_of_the_order_date_is_kept(): void
    {
        $order = $this->order('10');
        app(ChangeSetting::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), 'procurement.tax.rate', null, '15', today()->addDay());

        $this->travel(2)->days();
        $this->order('20', $order, orderedOn: $order->ordered_on->toDateString());
        $this->assertSame(['12.0000', '1443000.00'], [$order->refresh()->tax_rate, $order->grand_total]);

        $this->order('20', $order);
        $this->assertSame('15.0000', $order->refresh()->tax_rate);
    }

    public function test_a_discount_larger_than_the_purchase_is_refused(): void
    {
        Livewire::actingAs($this->officer)
            ->withQueryParams(['permintaan' => $this->requisition->id])
            ->test(OrderForm::class, ['project' => $this->project])
            ->set('vendor_id', (string) $this->vendor->id)
            ->set('lines.0.unit_price', '1.000')
            ->set('discount_amount', '100.001')
            ->call('save')
            ->assertDispatched('toast')
            ->assertNoRedirect();

        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertSame(RequisitionStatus::Approved, $this->requisition->refresh()->status);
    }

    public function test_an_inactive_vendor_cannot_receive_a_new_order(): void
    {
        $order = $this->order('10');
        $this->vendor->update(['is_active' => false]);
        $this->order('12', $order);

        $this->expectException(BusinessRuleViolation::class);
        app(SavePurchaseOrder::class)->handle($this->officer, $this->project, null, [
            'vendor_id' => $this->vendor->id, 'ordered_on' => today()->toDateString(), 'delivery_on' => null, 'delivery_address' => null,
            'terms' => null, 'tax_mode' => TaxMode::None, 'discount_amount' => '0',
        ], [['requisition_item_id' => $this->requested->id, 'unit_id' => $this->requested->unit_id, 'quantity' => '1', 'unit_price' => '1', 'discount_rate' => '0', 'notes' => null]]);
    }

    public function test_only_people_who_buy_and_see_prices_write_orders(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->order('10', user: $this->memberOf($this->project, DefaultRole::SiteSupervisor));
    }

    public function test_an_order_of_another_project_is_not_found(): void
    {
        $other = PurchaseOrder::factory()->create();

        $this->actingAs($this->officer)->get(route('procurement.orders.show', [$this->project, $other]))->assertNotFound();
        $this->actingAs($this->officer)->get(route('procurement.orders.pdf', [$this->project, $other]))->assertNotFound();
    }
}
