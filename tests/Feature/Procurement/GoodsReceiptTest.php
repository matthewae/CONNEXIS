<?php

namespace Tests\Feature\Procurement;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Unit;
use App\Core\Documents\Actions\ManageAttachments;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\PrivateFiles;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Actions\ChangeSetting;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Procurement\Actions\CancelGoodsReceipt;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Livewire\ReceiptForm;
use App\Modules\Procurement\Livewire\ReceiptShow;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GoodsReceiptTest extends TestCase
{
    private Project $project;

    private User $keeper;

    private User $manager;

    private Item $cement;

    private RequisitionItem $requested;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PrivateFiles::DISK);
        $this->project = Project::factory()->withModules()->create();
        $this->keeper = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->cement = Item::factory()->create(['name' => 'Semen Portland']);
        $this->requested = $this->request($this->cement, '100');
    }

    private function request(Item $item, string $quantity): RequisitionItem
    {
        return Requisition::factory()->for($this->project)->approved()->withItem($item, $quantity)->create()->items()->firstOrFail();
    }

    private function order(string $quantity = '100', string $price = '1000', ?RequisitionItem $requested = null): PurchaseOrder
    {
        return PurchaseOrder::factory()->for($this->project)->status(PurchaseOrderStatus::Approved)
            ->withLine($requested ?? $this->requested, $quantity, $price)->create();
    }

    private function receive(PurchaseOrder $order, string $quantity, bool $finalize = true, ?GoodsReceipt $draft = null, bool $withReceipt = true, string $rejected = '0', ?User $user = null, ?string $on = null): GoodsReceipt
    {
        return app(SaveGoodsReceipt::class)->handle($user ?? $this->keeper, $order, $draft, [
            'warehouse_id' => null, 'received_on' => $on ?? today()->toDateString(), 'delivery_note_number' => null, 'notes' => null,
        ], [[
            'purchase_order_item_id' => $order->items()->firstOrFail()->id, 'quantity' => $quantity,
            'rejected_quantity' => $rejected, 'rejection_reason' => $rejected === '0' ? null : 'Basah',
        ]], $withReceipt ? UploadedFile::fake()->image('bon.jpg') : null, $finalize);
    }

    public function test_deliveries_fill_the_stock_and_move_the_order_and_its_request_along(): void
    {
        $order = $this->order();

        $this->receive($order, '60');
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $order->refresh()->status);

        $this->receive($order, '40');

        $this->assertSame(PurchaseOrderStatus::Received, $order->refresh()->status);
        $this->assertSame(RequisitionStatus::Completed, $this->requested->requisition->refresh()->status);
        $balance = StockBalance::query()->sole();
        $this->assertSame(['100.0000', '100000.00'], [$balance->quantity, $balance->value]);
        $this->assertSame($order->vendor_id, StockMovement::query()->firstOrFail()->vendor_id);
    }

    public function test_deliveries_together_cost_exactly_what_was_paid(): void
    {
        $order = $this->order('3', '0');
        $order->items()->update(['line_total' => '100']);
        $order->update(['subtotal' => '100', 'grand_total' => '100']);

        $costs = array_map(fn (): ?string => $this->receive($order, '1')->items()->sole()->total_cost, range(1, 3));

        $this->assertSame(['33.33', '33.34', '33.33'], $costs);
        $this->assertSame('100.00', StockBalance::query()->sole()->value);
    }

    public function test_discount_and_tax_of_the_whole_purchase_are_part_of_the_cost(): void
    {
        $order = $this->order('100', '1000');
        $order->update(['tax_mode' => TaxMode::Exclusive, 'discount_total' => '10000', 'discount_amount' => '10000', 'tax_base' => '90000', 'tax_total' => '9900', 'grand_total' => '99900']);

        $this->receive($order, '100');

        $this->assertSame('99900.00', StockBalance::query()->sole()->value);
    }

    public function test_a_company_that_credits_its_tax_keeps_it_out_of_the_cost(): void
    {
        app(ChangeSetting::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), 'procurement.tax.in_cost', null, false, today());
        $order = $this->order('100', '1000');
        $order->update(['tax_mode' => TaxMode::Exclusive, 'tax_base' => '100000', 'tax_total' => '11000', 'grand_total' => '111000']);

        $this->receive($order, '100');

        $this->assertSame('100000.00', StockBalance::query()->sole()->value);
    }

    public function test_a_draft_leaves_the_stock_alone_until_it_is_final(): void
    {
        $order = $this->order();
        $draft = $this->receive($order, '60', finalize: false);

        $this->assertSame([GoodsReceiptStatus::Draft, 0], [$draft->status, StockMovement::query()->count()]);

        $this->receive($order, '50', finalize: false, draft: $draft);
        app(SaveGoodsReceipt::class)->finalize($this->keeper, $draft);

        $this->assertSame('50.0000', StockBalance::query()->sole()->quantity);
        $this->assertSame('50.0000', $order->items()->sole()->received_quantity);
    }

    public function test_goods_do_not_enter_the_stock_without_the_receipt_of_the_shop(): void
    {
        $order = $this->order();

        try {
            $this->receive($order, '60', withReceipt: false);
            $this->fail('A receipt was made final without proof.');
        } catch (BusinessRuleViolation $violation) {
            $this->assertStringContainsString('Lampirkan foto bon', $violation->getMessage());
        }

        $this->assertSame(0, GoodsReceipt::query()->count());

        app(ManageAttachments::class)->add($this->memberOf($this->project, DefaultRole::ProcurementOfficer), $order, AttachmentKind::Receipt, UploadedFile::fake()->image('bon.jpg'));
        $this->assertSame(GoodsReceiptStatus::Final, $this->receive($order, '60', withReceipt: false)->status, 'The receipt may also hang on the purchase.');
    }

    public function test_the_receipt_of_the_shop_can_be_made_optional(): void
    {
        app(ChangeSetting::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), 'procurement.receipt.required', null, false, today());

        $this->assertSame(GoodsReceiptStatus::Final, $this->receive($this->order(), '60', withReceipt: false)->status);
    }

    public function test_more_than_was_ordered_is_refused(): void
    {
        $order = $this->order();
        $this->receive($order, '60');

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('Semen Portland yang belum datang tinggal 40');

        $this->receive($order, '40.5');
    }

    public function test_two_drafts_cannot_together_exceed_the_order(): void
    {
        $order = $this->order();
        $first = $this->receive($order, '60', finalize: false);
        $second = $this->receive($order, '60', finalize: false);
        app(SaveGoodsReceipt::class)->finalize($this->keeper, $first);

        $this->expectException(BusinessRuleViolation::class);

        app(SaveGoodsReceipt::class)->finalize($this->keeper, $second);
    }

    public function test_rejected_goods_are_remembered_but_do_not_enter_the_stock(): void
    {
        $order = $this->order();

        $receipt = $this->receive($order, '90', rejected: '10');

        $this->assertSame(['10.0000', 'Basah'], [$receipt->items()->sole()->rejected_quantity, $receipt->items()->sole()->rejection_reason]);
        $this->assertSame('90.0000', StockBalance::query()->sole()->quantity);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $order->refresh()->status, 'The vendor still owes the replacement.');
    }

    public function test_goods_bought_in_a_larger_unit_enter_the_stock_in_the_base_unit(): void
    {
        $sack = Unit::factory()->create();
        $this->cement->conversions()->create(['unit_id' => $sack->id, 'factor' => '40']);
        $order = $this->order('100');
        $order->items()->update(['unit_id' => $sack->id, 'unit_factor' => '40', 'quantity' => '2.5', 'unit_price' => '40000']);

        $this->receive($order, '2');

        $this->assertSame(['80.0000', '80000.00'], array_values(StockBalance::query()->sole()->only(['quantity', 'value'])));
    }

    public function test_things_registered_one_by_one_are_received_without_stock(): void
    {
        $drill = $this->request(Item::factory()->create(['tracking' => ItemTracking::Unit]), '2');
        $order = $this->order('2', '500000', $drill);

        $this->receive($order, '2');

        $this->assertSame(PurchaseOrderStatus::Received, $order->refresh()->status);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_goods_cannot_arrive_before_they_were_ordered(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->receive($this->order(), '60', on: today()->subDay()->toDateString());
    }

    #[TestWith([PurchaseOrderStatus::Pending])]
    #[TestWith([PurchaseOrderStatus::Closed])]
    public function test_only_an_approved_order_receives_goods(PurchaseOrderStatus $status): void
    {
        $order = $this->order();
        $order->update(['status' => $status]);

        $this->expectException(BusinessRuleViolation::class);

        $this->receive($order, '60');
    }

    public function test_a_cancelled_receipt_takes_the_goods_back_out_and_reopens_the_order(): void
    {
        $order = $this->order();
        $receipt = $this->receive($order, '100');

        app(CancelGoodsReceipt::class)->handle($this->manager, $receipt, 'Salah PO');

        $this->assertSame([GoodsReceiptStatus::Cancelled, PurchaseOrderStatus::Approved], [$receipt->refresh()->status, $order->refresh()->status]);
        $this->assertSame(['0.0000', '0.00'], array_values(StockBalance::query()->sole()->only(['quantity', 'value'])));
        $this->assertSame(2, StockMovement::query()->count());
        $this->assertSame(RequisitionStatus::Purchasing, $this->requested->requisition->refresh()->status);
    }

    public function test_the_buyer_and_the_keeper_have_separate_rights(): void
    {
        $order = $this->order();
        $receipt = $this->receive($order, '10');

        try {
            app(CancelGoodsReceipt::class)->handle($this->keeper, $receipt, 'Salah PO');
            $this->fail('The keeper cancelled a receipt.');
        } catch (AuthorizationException) {
            $this->assertSame(GoodsReceiptStatus::Final, $receipt->refresh()->status);
        }

        $this->expectException(AuthorizationException::class);
        $this->receive($order, '10', user: $this->memberOf($this->project, DefaultRole::ProcurementOfficer));
    }

    public function test_the_form_starts_with_everything_that_is_still_expected(): void
    {
        $order = $this->order();
        $this->receive($order, '60');
        $line = $order->items()->sole();

        $form = Livewire::actingAs($this->keeper)->test(ReceiptForm::class, ['project' => $this->project, 'order' => $order])
            ->assertSet("lines.{$line->id}.quantity", '40')
            ->assertDontSee('1.000')
            ->set("lines.{$line->id}.quantity", '35')
            ->set("lines.{$line->id}.rejected_quantity", '5')
            ->call('save', true)
            ->assertHasErrors("lines.{$line->id}.rejection_reason");

        $form->set("lines.{$line->id}.rejection_reason", 'Karung sobek')
            ->set('file', UploadedFile::fake()->image('bon.jpg'))
            ->call('save', true)
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame('95.0000', StockBalance::query()->sole()->quantity);
    }

    public function test_an_empty_delivery_is_refused(): void
    {
        $order = $this->order();
        $line = $order->items()->sole();

        Livewire::actingAs($this->keeper)->test(ReceiptForm::class, ['project' => $this->project, 'order' => $order])
            ->set("lines.{$line->id}.quantity", '0')
            ->call('save', false)
            ->assertHasErrors('lines');
    }

    public function test_the_page_shows_the_value_only_to_people_who_may_see_prices(): void
    {
        $receipt = $this->receive($this->order('100', '12345'), '100');
        $url = route('procurement.receipts.show', [$this->project, $receipt]);

        $this->actingAs($this->keeper)->get($url)->assertOk()->assertSee('Semen Portland')->assertDontSee('1.234.500');
        $this->actingAs($this->memberOf($this->project, DefaultRole::FinanceOfficer))->get($url)->assertOk()->assertSee('1.234.500');
    }

    public function test_a_draft_without_proof_waits_on_its_page_and_can_be_thrown_away(): void
    {
        $order = $this->order();
        $draft = $this->receive($order, '60', finalize: false, withReceipt: false);

        Livewire::actingAs($this->keeper)->test(ReceiptShow::class, ['project' => $this->project, 'receipt' => $draft])
            ->assertSee('Foto bon atau nota belum ada')
            ->call('finalize')->assertDispatched('toast')->assertNoRedirect()
            ->call('discard')->assertRedirect();

        $this->assertSame([GoodsReceiptStatus::Cancelled, PurchaseOrderStatus::Approved], [$draft->refresh()->status, $order->refresh()->status]);
    }

    public function test_a_receipt_cannot_be_opened_through_another_project(): void
    {
        $receipt = $this->receive($this->order(), '10');
        $other = Project::factory()->withModules()->create();
        $keeper = $this->memberOf($other, DefaultRole::WarehouseOfficer);

        $this->actingAs($keeper)->get(route('procurement.receipts.show', [$other, $receipt]))->assertNotFound();
        $this->actingAs($keeper)->get(route('procurement.orders.receive', [$other, $receipt->order]))->assertNotFound();
    }
}
