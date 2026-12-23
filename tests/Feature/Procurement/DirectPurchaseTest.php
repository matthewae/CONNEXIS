<?php

namespace Tests\Feature\Procurement;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\DocumentFiles;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Actions\ChangeSetting;
use App\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Procurement\Actions\CancelGoodsReceipt;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Livewire\DirectPurchaseForm;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class DirectPurchaseTest extends TestCase
{
    private Project $project;

    private User $buyer;

    private Item $nails;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DocumentFiles::DISK);
        $this->project = Project::factory()->withModules()->create();
        $this->buyer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);
        $this->nails = Item::factory()->create(['name' => 'Paku 5 cm']);
    }

    private function fillForm(string $choice, string $quantity = '5', string $price = '20.000', bool $withReceipt = true): Testable
    {
        $form = Livewire::actingAs($this->buyer)->test(DirectPurchaseForm::class, ['project' => $this->project])
            ->set('vendor_id', (string) Vendor::factory()->create()->id)
            ->set('lines', [['key' => 'a', 'choice' => $choice, 'unit_id' => (string) $this->nails->unit_id, 'quantity' => $quantity, 'unit_price' => $price, 'discount_rate' => '0']]);

        return $withReceipt ? $form->set('file', UploadedFile::fake()->image('bon.jpg')) : $form;
    }

    public function test_a_cash_purchase_is_bought_received_and_in_stock_at_once(): void
    {
        $this->fillForm("b{$this->nails->id}")->call('save')->assertHasNoErrors()->assertRedirect();

        $order = PurchaseOrder::query()->sole();
        $this->assertSame([PurchaseOrderType::Direct, PurchaseOrderStatus::Received, '100000.00'], [$order->type, $order->status, $order->grand_total]);
        $this->assertStringContainsString('/BT/', $order->number);
        $this->assertTrue($order->hasAttachment(AttachmentKind::Receipt));
        $this->assertSame(GoodsReceiptStatus::Final, GoodsReceipt::query()->sole()->status);
        $this->assertSame(['5.0000', '100000.00'], array_values(StockBalance::query()->sole()->only(['quantity', 'value'])));

        $this->actingAs($this->buyer)->get(route('procurement.orders.show', [$this->project, $order]))->assertOk()->assertSee(GoodsReceipt::query()->sole()->number);
    }

    public function test_a_cash_purchase_can_settle_an_approved_request(): void
    {
        $requisition = Requisition::factory()->for($this->project)->approved()->withItem($this->nails, '5')->create();

        $this->fillForm("p{$requisition->items()->sole()->id}")->call('save')->assertHasNoErrors();

        $this->assertSame(RequisitionStatus::Completed, $requisition->refresh()->status);
    }

    public function test_a_purchase_above_the_limit_of_the_project_must_be_an_order(): void
    {
        app(ChangeSetting::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), 'procurement.direct.limit', $this->project, 99999, today());

        $this->fillForm("b{$this->nails->id}")->call('save')
            ->assertDispatched('toast', fn (string $name, array $toast): bool => str_contains(json_encode($toast) ?: '', 'Beli tunai paling banyak Rp99.999'))
            ->assertNoRedirect();

        $this->assertSame([0, 0], [PurchaseOrder::query()->count(), StockMovement::query()->count()]);
    }

    public function test_a_cash_purchase_needs_a_photo_of_the_receipt(): void
    {
        $this->fillForm("b{$this->nails->id}", withReceipt: false)->call('save')->assertHasErrors(['file' => 'required']);
    }

    public function test_an_invented_choice_is_refused(): void
    {
        $this->fillForm('x1')->call('save')->assertHasErrors('lines.0.choice');
        $this->fillForm('b999999')->call('save')->assertNoRedirect();

        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_only_people_who_buy_for_the_project_get_the_form(): void
    {
        $url = route('procurement.orders.direct', $this->project);

        $this->actingAs($this->buyer)->get($url)->assertOk();
        $this->actingAs($this->memberOf($this->project, DefaultRole::WarehouseOfficer))->get($url)->assertForbidden();
        $this->actingAs($this->memberOf($this->project, DefaultRole::SiteSupervisor))->get($url)->assertForbidden();
    }

    public function test_cancelling_the_receipt_cancels_the_purchase_too(): void
    {
        $this->fillForm("b{$this->nails->id}")->call('save');

        app(CancelGoodsReceipt::class)->handle($this->memberOf($this->project, DefaultRole::ProjectManager), GoodsReceipt::query()->sole(), 'Dikembalikan ke toko');

        $this->assertSame(PurchaseOrderStatus::Cancelled, PurchaseOrder::query()->sole()->status);
        $this->assertSame('0.0000', StockBalance::query()->sole()->quantity);
    }
}
