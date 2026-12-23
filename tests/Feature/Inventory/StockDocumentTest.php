<?php

namespace Tests\Feature\Inventory;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Models\AuditLog;
use App\Core\Backup\BackupStore;
use App\Core\Catalog\Actions\SaveItem;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Catalog\Models\Unit;
use App\Core\Costing\Models\CostEntry;
use App\Core\Notifications\UserNotice;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Core\System\RunMaintenance;
use App\Models\User;
use App\Modules\Inventory\Actions\CancelStockDocument;
use App\Modules\Inventory\Actions\RecordReturn;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Actions\SetMinimumStock;
use App\Modules\Inventory\CheckBalances;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class StockDocumentTest extends TestCase
{
    private Project $project;

    private User $keeper;

    private User $manager;

    private Warehouse $warehouse;

    private Item $cement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->keeper = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->warehouse = Warehouse::factory()->for($this->project)->create(['name' => 'Gudang A']);
        $this->cement = Item::factory()->create(['name' => 'Semen Portland']);
        ItemPrice::query()->create(['item_id' => $this->cement->id, 'price' => '60000', 'effective_from' => today()->subYear()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(StockDocumentType $type, string $quantity, array $data = [], ?Item $item = null, ?User $user = null, ?int $unitId = null, ?Project $project = null): StockDocument
    {
        $item ??= $this->cement;

        return app(RecordStockDocument::class)->handle($user ?? $this->keeper, $project ?? $this->project, $type, [
            'warehouse_id' => $this->warehouse->id, 'destination_warehouse_id' => null, 'occurred_on' => today()->toDateString(),
            'work_area' => 'Pengecoran kolom', 'received_by' => null, 'reason' => 'Hitung bulanan', ...$data,
        ], [['item_id' => $item->id, 'unit_id' => $unitId ?? $item->unit_id, 'quantity' => $quantity, 'notes' => null]]);
    }

    private function balance(?Warehouse $warehouse = null, ?Item $item = null): StockBalance
    {
        return StockBalance::query()->where('warehouse_id', ($warehouse ?? $this->warehouse)->id)->where('item_id', ($item ?? $this->cement)->id)->firstOrFail();
    }

    /**
     * @return array{string, string}
     */
    private function stock(?Warehouse $warehouse = null): array
    {
        $balance = $this->balance($warehouse);

        return [$balance->quantity, $balance->value];
    }

    private function decide(StockDocument $document, bool $isApproved = true): void
    {
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $document)->firstOrFail();

        $isApproved
            ? app(DecideApproval::class)->approve($this->manager, $request->id, 1)
            : app(DecideApproval::class)->reject($this->manager, $request->id, 1, 'Hitung ulang');
    }

    public function test_opening_stock_gets_the_reference_price_and_costs_the_project_nothing(): void
    {
        $document = $this->record(StockDocumentType::Opening, '40');

        $this->assertSame(StockDocumentStatus::Recorded, $document->status);
        $this->assertSame(['40.0000', '2400000.00'], $this->stock());
        $this->assertSame(0, CostEntry::query()->count());
    }

    public function test_opening_stock_is_refused_for_an_item_that_already_has_a_history(): void
    {
        $this->record(StockDocumentType::Opening, '40');

        $this->expectExceptionObject(new BusinessRuleViolation('Semen Portland sudah punya catatan di Gudang A. Pakai Cocokkan stok bila jumlahnya berbeda.'));

        $this->record(StockDocumentType::Opening, '5');
    }

    public function test_opening_stock_without_any_known_price_is_refused(): void
    {
        $sand = Item::factory()->create(['name' => 'Pasir']);

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('Pasir belum punya harga acuan');

        $this->record(StockDocumentType::Opening, '5', item: $sand);
    }

    public function test_issued_goods_leave_at_average_cost_and_are_charged_to_the_project(): void
    {
        $this->record(StockDocumentType::Opening, '3');
        StockBalance::query()->update(['value' => '100']);

        $document = $this->record(StockDocumentType::Issue, '1');
        $this->record(StockDocumentType::Issue, '2');

        $cost = CostEntry::query()->oldest('id')->firstOrFail();
        $this->assertSame(['33.33', '1.0000', true, 'material', $this->cement->id], [$cost->total_cost, $cost->quantity, $cost->is_chargeable, $cost->module, $cost->item_id]);
        $this->assertSame(['stock_document', $document->id], [$cost->source_type, $cost->source_id]);
        $this->assertSame(['0.0000', '0.00'], $this->stock(), 'No value may stay behind when the last goods leave.');
        $this->assertEqualsWithDelta(100, CostEntry::query()->sum('total_cost'), 0.001);
    }

    public function test_goods_are_counted_in_the_base_unit_whatever_unit_was_entered(): void
    {
        $sack = Unit::factory()->create();
        $this->cement->conversions()->create(['unit_id' => $sack->id, 'factor' => '40']);

        $this->record(StockDocumentType::Opening, '2.5', unitId: $sack->id);

        $this->assertSame(['100.0000', '6000000.00'], $this->stock());
    }

    public function test_more_than_the_stock_cannot_leave(): void
    {
        $this->record(StockDocumentType::Opening, '10');

        try {
            $this->record(StockDocumentType::Issue, '10.5');
            $this->fail('Stock went below zero.');
        } catch (BusinessRuleViolation $violation) {
            $this->assertStringContainsString('Stok Semen Portland di Gudang A tinggal 10', $violation->getMessage());
        }

        $this->assertSame('10.0000', $this->balance()->quantity);
        $this->assertSame(1, StockDocument::query()->count(), 'A refused transaction leaves no document.');
    }

    public function test_goods_cannot_leave_on_a_day_before_they_arrived(): void
    {
        $this->record(StockDocumentType::Opening, '10', ['occurred_on' => today()->subDays(3)->toDateString()]);

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('belum cukup');

        $this->record(StockDocumentType::Issue, '1', ['occurred_on' => today()->subDays(5)->toDateString()]);
    }

    public function test_an_earlier_issue_may_not_take_what_a_later_issue_already_used(): void
    {
        $this->record(StockDocumentType::Opening, '10', ['occurred_on' => today()->subDays(9)->toDateString()]);
        $this->record(StockDocumentType::Issue, '4', ['occurred_on' => today()->subDays(1)->toDateString()]);
        $this->record(StockDocumentType::Issue, '6', ['occurred_on' => today()->subDays(5)->toDateString()]);

        $this->assertSame('0.0000', $this->balance()->quantity);
        $this->expectException(BusinessRuleViolation::class);

        $this->record(StockDocumentType::Issue, '1', ['occurred_on' => today()->subDays(7)->toDateString()]);
    }

    public function test_returned_goods_come_back_at_the_cost_at_which_they_left(): void
    {
        $this->record(StockDocumentType::Opening, '3');
        StockBalance::query()->update(['value' => '100']);
        $issue = $this->record(StockDocumentType::Issue, '3');
        $line = $issue->items->firstOrFail();

        app(RecordReturn::class)->handle($this->keeper, $issue, today()->toDateString(), [$line->id => '1'], null);
        app(RecordReturn::class)->handle($this->keeper, $issue, today()->toDateString(), [$line->id => '2'], null);

        $this->assertSame(['3.0000', '100.00'], $this->stock());
        $this->assertEqualsWithDelta(0, CostEntry::query()->sum('total_cost'), 0.001);
        $this->assertSame(2, CostEntry::query()->whereNotNull('reverses_id')->count());

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('yang bisa kembali paling banyak 0');
        app(RecordReturn::class)->handle($this->keeper, $issue, today()->toDateString(), [$line->id => '0.5'], null);
    }

    public function test_a_transfer_moves_quantity_and_value_without_costing_the_project(): void
    {
        $other = Warehouse::factory()->for($this->project)->create();
        $this->record(StockDocumentType::Opening, '10');

        $this->record(StockDocumentType::Transfer, '4', ['destination_warehouse_id' => $other->id]);

        $this->assertSame(['6.0000', '360000.00'], $this->stock());
        $this->assertSame(['4.0000', '240000.00'], $this->stock($other));
        $this->assertSame(0, CostEntry::query()->count());
    }

    public function test_goods_cannot_be_moved_to_a_warehouse_of_a_project_the_user_does_not_work_for(): void
    {
        $foreign = Warehouse::factory()->create();
        $this->record(StockDocumentType::Opening, '10');

        $this->expectException(BusinessRuleViolation::class);

        $this->record(StockDocumentType::Transfer, '4', ['destination_warehouse_id' => $foreign->id]);
    }

    public function test_only_company_staff_can_use_a_central_warehouse(): void
    {
        $central = Warehouse::factory()->central()->create();
        $company = $this->userWithRole(DefaultRole::WarehouseOfficer);
        $this->record(StockDocumentType::Opening, '10', ['warehouse_id' => $central->id], user: $company);

        $this->record(StockDocumentType::Issue, '2', ['warehouse_id' => $central->id], user: $company);
        $this->assertSame($this->project->id, CostEntry::query()->firstOrFail()->project_id);

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('Gudang ini tidak bisa dipakai lagi');
        $this->record(StockDocumentType::Issue, '1', ['warehouse_id' => $central->id]);
    }

    public function test_a_count_that_differs_changes_the_stock_only_after_approval(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $count = $this->record(StockDocumentType::Adjustment, '8');

        $this->assertSame(StockDocumentStatus::Pending, $count->status);
        $this->assertSame('10.0000', $this->balance()->quantity);

        $this->decide($count);

        $this->assertSame(StockDocumentStatus::Recorded, $count->refresh()->status);
        $this->assertSame(['8.0000', '480000.00'], $this->stock());
        $loss = CostEntry::query()->sole();
        $this->assertSame(['120000.00', false], [$loss->total_cost, $loss->is_chargeable], 'A client never pays for lost goods.');
    }

    public function test_goods_that_moved_while_a_count_waited_are_not_corrected_twice(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $count = $this->record(StockDocumentType::Adjustment, '12');
        $this->record(StockDocumentType::Issue, '3');

        $this->decide($count);

        $this->assertSame(['9.0000', '540000.00'], $this->stock());
    }

    public function test_a_count_that_matches_needs_no_approval_and_a_rejected_one_changes_nothing(): void
    {
        $this->record(StockDocumentType::Opening, '10');

        $this->assertSame(StockDocumentStatus::Recorded, $this->record(StockDocumentType::Adjustment, '10')->status);

        $count = $this->record(StockDocumentType::Adjustment, '1');
        $this->decide($count, isApproved: false);

        $this->assertSame(StockDocumentStatus::Rejected, $count->refresh()->status);
        $this->assertSame('10.0000', $this->balance()->quantity);
    }

    public function test_the_same_goods_cannot_be_counted_twice_at_once(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $this->record(StockDocumentType::Adjustment, '9');

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('masih menunggu persetujuan');

        $this->record(StockDocumentType::Adjustment, '8');
    }

    public function test_a_cancelled_issue_restores_stock_and_cost_but_keeps_the_history(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $issue = $this->record(StockDocumentType::Issue, '4');

        app(CancelStockDocument::class)->handle($this->manager, $issue, 'Salah barang');

        $this->assertSame(['10.0000', '600000.00'], $this->stock());
        $this->assertEqualsWithDelta(0, CostEntry::query()->sum('total_cost'), 0.001);
        $this->assertSame(3, StockMovement::query()->count());
        $this->assertSame('Salah barang', AuditLog::query()->where('action', 'voided')->sole()->note);

        $this->expectException(BusinessRuleViolation::class);
        app(CancelStockDocument::class)->handle($this->manager, $issue, 'Lagi');
    }

    public function test_an_issue_of_which_goods_came_back_cannot_be_cancelled(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $issue = $this->record(StockDocumentType::Issue, '4');
        app(RecordReturn::class)->handle($this->keeper, $issue, today()->toDateString(), [$issue->items->firstOrFail()->id => '1'], null);

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('Batalkan dulu pencatatan barang kembalinya');

        app(CancelStockDocument::class)->handle($this->manager, $issue, 'Salah barang');
    }

    public function test_the_person_who_keeps_the_stock_cannot_cancel_a_transaction(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $issue = $this->record(StockDocumentType::Issue, '4');

        $this->expectException(AuthorizationException::class);

        app(CancelStockDocument::class)->handle($this->keeper, $issue, 'Salah barang');
    }

    public function test_someone_who_may_only_look_cannot_move_stock(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->record(StockDocumentType::Opening, '10', user: $this->memberOf($this->project, DefaultRole::SiteSupervisor));
    }

    public function test_a_closed_project_can_only_clear_its_warehouse(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $this->project->update(['status' => ProjectStatus::Completed]);
        $elsewhere = Warehouse::factory()->for($this->project)->create();

        $this->record(StockDocumentType::Transfer, '1', ['destination_warehouse_id' => $elsewhere->id]);
        $this->assertSame('9.0000', $this->balance()->quantity);

        $this->expectException(BusinessRuleViolation::class);
        $this->record(StockDocumentType::Issue, '1');
    }

    public function test_things_that_are_registered_one_by_one_do_not_enter_the_stock(): void
    {
        $drill = Item::factory()->create(['tracking' => ItemTracking::Unit]);

        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('dicatat satu per satu');

        $this->record(StockDocumentType::Opening, '1', item: $drill);
    }

    public function test_the_book_cannot_be_changed_or_deleted(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $movement = StockMovement::query()->sole();

        try {
            $movement->update(['quantity_in' => '99']);
            $this->fail('A movement was changed.');
        } catch (LogicException) {
            $this->assertSame('10.0000', $movement->refresh()->quantity_in);
        }

        $this->expectException(LogicException::class);
        $movement->delete();
    }

    public function test_the_keeper_is_told_once_when_stock_reaches_its_minimum(): void
    {
        Notification::fake();
        $this->record(StockDocumentType::Opening, '10');
        app(SetMinimumStock::class)->handle($this->keeper, $this->balance(), '6');

        $this->record(StockDocumentType::Issue, '3');
        Notification::assertNothingSent();

        $this->record(StockDocumentType::Issue, '1');
        $this->record(StockDocumentType::Issue, '1');

        Notification::assertSentToTimes($this->keeper, UserNotice::class, 1);
        Notification::assertNotSentTo($this->manager, UserNotice::class);
    }

    public function test_the_nightly_check_finds_stock_that_was_changed_outside_the_application(): void
    {
        $this->record(StockDocumentType::Opening, '10');
        $this->record(StockDocumentType::Issue, '0.3333');
        $this->assertNull(app(CheckBalances::class)->run());

        DB::table('stock_balances')->update(['quantity' => '12']);

        $this->assertStringContainsString('Semen Portland di Gudang A', (string) app(CheckBalances::class)->run()?->message);
    }

    public function test_administrators_are_told_about_wrong_stock_and_the_backup_still_runs(): void
    {
        Notification::fake();
        Storage::fake('local');
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
        $this->record(StockDocumentType::Opening, '10');
        DB::table('stock_balances')->update(['quantity' => '12']);

        $this->travelTo(today()->addDay()->setTime(1, 0));
        app(RunMaintenance::class)();

        Notification::assertSentTo($administrator, UserNotice::class, fn (UserNotice $notice): bool => $notice->title === 'Stok tidak cocok dengan catatannya');
        $this->assertCount(1, app(BackupStore::class)->all());
    }

    public function test_the_way_an_item_in_stock_is_counted_cannot_change(): void
    {
        $this->record(StockDocumentType::Opening, '10');

        $this->expectException(BusinessRuleViolation::class);

        app(SaveItem::class)->handle($this->cement, [
            'code' => $this->cement->code, 'name' => $this->cement->name, 'item_category_id' => $this->cement->item_category_id,
            'unit_id' => $this->cement->unit_id, 'tracking' => ItemTracking::Unit->value, 'specification' => null, 'is_active' => true,
        ], []);
    }
}
