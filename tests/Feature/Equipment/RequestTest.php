<?php

namespace Tests\Feature\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\CancelMovement;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\Livewire\MovementForm;
use App\Modules\Equipment\Livewire\SiteIndex;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Procurement\Actions\CancelGoodsReceipt;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use App\Modules\Procurement\Livewire\ReceiptShow;
use App\Modules\Procurement\Livewire\RequisitionShow;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Equipment that a project requested arrives by purchase, or from the store of the company.
 */
class RequestTest extends TestCase
{
    private Project $project;

    private User $officer;

    private User $keeper;

    private Item $mixer;

    private RequisitionItem $requested;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->officer = $this->userWithRole(DefaultRole::EquipmentOfficer);
        $this->keeper = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $this->mixer = Item::factory()->create(['name' => 'Molen beton', 'tracking' => ItemTracking::Unit]);
        $this->requested = Requisition::factory()->for($this->project)->approved()->withItem($this->mixer, '3')->create()->items()->sole();
    }

    private function receive(string $quantity, ?PurchaseOrder $order = null): GoodsReceipt
    {
        $order ??= PurchaseOrder::factory()->for($this->project)->status(PurchaseOrderStatus::Approved)->withLine($this->requested, $quantity, '10000000')->create();

        return app(SaveGoodsReceipt::class)->handle($this->keeper, $order, null, [
            'warehouse_id' => null, 'received_on' => today()->toDateString(), 'delivery_note_number' => null, 'notes' => null,
        ], [[
            'purchase_order_item_id' => $order->items()->sole()->id, 'quantity' => $quantity, 'rejected_quantity' => '0', 'rejection_reason' => null,
        ]], UploadedFile::fake()->image('bon.jpg'), true);
    }

    /**
     * @param  list<EquipmentUnit>  $units
     */
    private function send(array $units): EquipmentMovement
    {
        return app(RecordMovement::class)->handle($this->officer, MovementType::Transfer, null, [
            'moved_on' => today(), 'to_project_id' => $this->project->id, 'requisition_id' => $this->requested->requisition_id,
        ], array_map(fn (EquipmentUnit $unit): array => ['unit_id' => $unit->id, 'condition' => UnitCondition::Good, 'notes' => null], $units));
    }

    private function openCount(): int
    {
        return array_sum(array_column(app(RequestFulfilment::class)->open($this->project), 'count'));
    }

    public function test_bought_equipment_goes_to_the_list_of_equipment_and_not_to_the_stock(): void
    {
        $order = PurchaseOrder::factory()->for($this->project)->status(PurchaseOrderStatus::Approved)->withLine($this->requested, '3', '0')->create();
        $order->items()->update(['line_total' => '10000000']);
        $order->update(['subtotal' => '10000000', 'grand_total' => '10000000']);
        $receipt = $this->receive('3', $order);

        $units = EquipmentUnit::query()->orderBy('id')->get();
        $this->assertSame(['3333333.33', '3333333.34', '3333333.33'], $units->pluck('acquisition_cost')->all());
        $this->assertTrue($units->every(fn (EquipmentUnit $unit): bool => $unit->project_id === $this->project->id && $unit->ownership === Ownership::Owned));
        $this->assertSame(0, StockBalance::query()->count());
        $this->assertSame(RequisitionStatus::Completed, $this->requested->requisition->refresh()->status);
        Livewire::actingAs($this->manager())->test(ReceiptShow::class, ['project' => $this->project, 'receipt' => $receipt])->assertSee('Alat yang masuk daftar alat ikut batal');
    }

    public function test_equipment_is_received_in_whole_pieces(): void
    {
        $this->assertThrows(fn () => $this->receive('1.5'), BusinessRuleViolation::class, 'bilangan bulat');

        $this->assertSame([0, 0], [EquipmentUnit::query()->count(), GoodsReceipt::query()->count()]);
    }

    public function test_cancelling_the_receipt_takes_its_units_from_the_list(): void
    {
        $receipt = $this->receive('2');
        app(CancelGoodsReceipt::class)->handle($this->manager(), $receipt, 'Salah kirim');

        $this->assertSame([UnitStatus::Cancelled], EquipmentUnit::query()->get()->pluck('status')->unique()->all());
        $this->assertSame(RequisitionStatus::Purchasing, $this->requested->requisition->refresh()->status);
    }

    public function test_a_receipt_stays_when_one_of_its_units_was_moved_already(): void
    {
        $receipt = $this->receive('2');
        $unit = EquipmentUnit::query()->firstOrFail();
        app(RecordMovement::class)->handle($this->officer, MovementType::Issue, $this->project, ['moved_on' => today(), 'received_by' => 'Pak Darto'], [['unit_id' => $unit->id, 'condition' => UnitCondition::Good, 'notes' => null]]);

        $this->assertThrows(fn () => app(CancelGoodsReceipt::class)->handle($this->manager(), $receipt, 'Salah kirim'), BusinessRuleViolation::class, 'lebih baru');
        $this->assertSame(UnitStatus::InUse, $unit->refresh()->status);
    }

    public function test_the_arrival_of_bought_units_is_cancelled_through_the_receipt_only(): void
    {
        $this->receive('1');

        $this->assertThrows(
            fn () => app(CancelMovement::class)->handle($this->manager(), EquipmentMovement::query()->sole(), 'Salah'),
            BusinessRuleViolation::class, 'Batalkan penerimaan barangnya',
        );
    }

    public function test_units_from_the_store_count_for_the_request(): void
    {
        $units = EquipmentUnit::factory()->count(2)->create(['item_id' => $this->mixer->id])->all();

        $movement = $this->send($units);

        $this->assertSame(1, $this->openCount());
        $this->assertSame(RequisitionStatus::Purchasing, $this->requested->requisition->refresh()->status);
        Livewire::actingAs($this->officer)->test(RequisitionShow::class, ['project' => $this->project, 'requisition' => $this->requested->requisition])
            ->assertSee(['Dipenuhi tanpa pembelian', $movement->number, '2 dari 2']);

        app(CancelMovement::class)->handle($this->userWithRole(DefaultRole::ProjectManager), $movement, 'Salah kirim');
        $this->assertSame(3, $this->openCount());
        $this->assertSame(RequisitionStatus::Approved, $this->requested->requisition->refresh()->status);
    }

    public function test_more_units_than_requested_may_be_sent_but_count_only_once(): void
    {
        $this->receive('2');

        $this->send(EquipmentUnit::factory()->count(3)->create(['item_id' => $this->mixer->id])->all());

        $this->assertSame(0, $this->openCount());
        $this->assertSame(RequisitionStatus::Completed, $this->requested->requisition->refresh()->status);
    }

    public function test_a_request_for_something_else_cannot_be_chosen(): void
    {
        $this->assertThrows(fn () => $this->send([EquipmentUnit::factory()->create()]), BusinessRuleViolation::class, 'tidak meminta alat ini');
        $this->assertSame(0, EquipmentMovement::query()->where('type', MovementType::Transfer)->count());
    }

    public function test_the_project_page_leads_from_a_request_to_the_store(): void
    {
        EquipmentUnit::factory()->create(['item_id' => $this->mixer->id]);

        Livewire::actingAs($this->officer)->test(SiteIndex::class, ['project' => $this->project])->assertSee(['Molen beton', $this->requested->requisition->number]);
        Livewire::actingAs($this->officer)->withQueryParams(['ke' => $this->project->id, 'permintaan' => $this->requested->requisition_id])
            ->test(MovementForm::class, ['type' => 'pindah'])
            ->assertSet('destination', (string) $this->project->id)
            ->assertSet('requisition_id', (string) $this->requested->requisition_id)
            ->assertSee($this->requested->requisition->number);
    }

    private function manager(): User
    {
        return $this->memberOf($this->project, DefaultRole::ProjectManager);
    }
}
