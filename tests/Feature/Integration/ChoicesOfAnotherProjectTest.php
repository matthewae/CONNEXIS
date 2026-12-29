<?php

namespace Tests\Feature\Integration;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\RegisterUnits;
use App\Modules\Equipment\Livewire\MovementForm;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Livewire\DocumentForm;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Procurement\Actions\SaveRequisition;
use App\Modules\Procurement\Livewire\DirectPurchaseForm;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Workforce\Actions\PlanOvertime;
use App\Modules\Workforce\Actions\RecordAttendance;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Livewire\CashAdvanceForm;
use App\Modules\Workforce\Livewire\OvertimeShow;
use App\Modules\Workforce\Livewire\WorkerForm;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\WorkerClass;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A form lists only what belongs to its project, but the number it sends back can be changed on the way.
 * Every form is therefore sent twice: with a choice of its own project, and with one of another project.
 */
class ChoicesOfAnotherProjectTest extends TestCase
{
    private Project $here;

    private Project $elsewhere;

    private User $owner;

    /** @var array<int, User> by project */
    private array $managers = [];

    private Item $cement;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-06-10 10:00');
        [$this->here, $this->elsewhere] = Project::factory()->count(2)->withModules()->create()->each(function (Project $project): void {
            $this->managers[$project->id] = $this->memberOf($project, DefaultRole::ProjectManager);
        })->all();
        $this->owner = $this->userWithRole(DefaultRole::SuperAdministrator);
        $this->cement = Item::factory()->create();
    }

    public function test_goods_leave_only_a_store_of_this_project(): void
    {
        $this->onlyFromHere(DefaultRole::WarehouseOfficer, 'stock_movements', fn (Warehouse $store) => Livewire::test(DocumentForm::class, ['project' => $this->here, 'type' => 'keluar'])
            ->set(['warehouse_id' => (string) $store->id, 'work_area' => 'Teras', 'lines' => [$this->line('10')]])
            ->call('save'), $this->storeWithCement(...));
    }

    public function test_goods_are_moved_only_to_a_store_the_sender_manages(): void
    {
        $source = $this->storeWithCement($this->here);

        $this->onlyFromHere(DefaultRole::WarehouseOfficer, 'stock_movements', fn (Warehouse $store) => Livewire::test(DocumentForm::class, ['project' => $this->here, 'type' => 'pindah'])
            ->set(['warehouse_id' => (string) $source->id, 'destination_warehouse_id' => (string) $store->id, 'lines' => [$this->line('10')]])
            ->call('save'), fn (Project $project): Warehouse => Warehouse::query()->create(['project_id' => $project->id, 'name' => 'Gudang kedua']));
    }

    public function test_a_cash_purchase_fills_only_a_store_of_this_project(): void
    {
        $this->onlyFromHere(DefaultRole::ProcurementOfficer, 'goods_receipts', fn (Warehouse $store) => $this->buy($store, ['choice' => "b{$this->cement->id}"]), $this->storeWithCement(...));
    }

    public function test_a_cash_purchase_answers_only_requests_of_this_project(): void
    {
        $store = $this->storeWithCement($this->here);

        $this->onlyFromHere(DefaultRole::ProcurementOfficer, 'goods_receipts', fn (RequisitionItem $line) => $this->buy($store, ['choice' => "p{$line->id}"]), function (Project $project): RequisitionItem {
            $requisition = app(SaveRequisition::class)->handle($this->owner, $project, null, [
                'purpose' => 'Cor kolom', 'needed_on' => '2026-06-12', 'notes' => null,
            ], [['item_id' => $this->cement->id, 'unit_id' => $this->cement->unit_id, 'quantity' => '5', 'notes' => null]], submit: true);
            app(DecideApproval::class)->approve($this->managers[$project->id], ApprovalRequest::query()->whereMorphedTo('approvable', $requisition)->sole()->id, 1);

            return $requisition->items()->sole();
        });
    }

    public function test_a_cash_advance_goes_only_to_the_crew_of_this_project(): void
    {
        $this->onlyFromHere(DefaultRole::WorkforceAdministrator, 'cash_advances', fn (Worker $worker) => Livewire::test(CashAdvanceForm::class, ['project' => $this->here])
            ->set(['worker_id' => (string) $worker->id, 'amount' => '100000', 'purpose' => 'Berobat'])
            ->call('save'), $this->worker(...));
    }

    public function test_only_the_crew_of_this_project_joins_an_overtime(): void
    {
        $overtime = app(PlanOvertime::class)->pick($this->owner, $this->here, today(), new OvertimePlan('Cor kolom', '18:00'), [$this->worker($this->here)->id]);

        $this->onlyFromHere(DefaultRole::SiteSupervisor, 'overtime_candidates', fn (Worker $worker) => Livewire::test(OvertimeShow::class, ['project' => $this->here, 'overtime' => OvertimeAssignment::query()->findOrFail($overtime->id)])
            ->set('worker_id', (string) $worker->id)
            ->call('addWorker'), $this->worker(...));
    }

    public function test_a_worker_is_registered_only_in_a_project_of_the_manager(): void
    {
        $position = Position::query()->firstOrCreate(['name' => 'Tukang kayu']);

        $this->onlyFromHere(DefaultRole::WorkforceAdministrator, 'workers', fn (Project $project) => Livewire::test(WorkerForm::class)
            ->set(['name' => 'Rudi', 'class' => WorkerClass::External->value, 'position_id' => (string) $position->id, 'project_id' => (string) $project->id, 'starts_on' => '2026-06-10'])
            ->call('save'), fn (Project $project): Project => $project);
    }

    public function test_only_equipment_at_this_project_is_handed_over_here(): void
    {
        $this->onlyFromHere(DefaultRole::SiteSupervisor, 'equipment_movements', fn (EquipmentUnit $unit) => Livewire::test(MovementForm::class, ['project' => $this->here, 'type' => 'serahkan'])
            ->set(['received_by' => 'Mandor', "rows.{$unit->id}" => ['selected' => true, 'condition' => UnitCondition::Good->value, 'notes' => '']])
            ->call('save'), $this->unit(...));
    }

    public function test_equipment_is_sent_only_to_a_project_the_sender_can_see(): void
    {
        $unit = $this->unit($this->here);

        $this->refuses('equipment_movements', fn () => Livewire::actingAs($this->memberOf($this->here, DefaultRole::SiteSupervisor))->test(MovementForm::class, ['project' => $this->here, 'type' => 'pindah'])
            ->set(['destination' => (string) $this->elsewhere->id, "rows.{$unit->id}" => ['selected' => true, 'condition' => UnitCondition::Good->value, 'notes' => '']])
            ->call('save'));
    }

    /**
     * @template TChoice
     *
     * @param  Closure(TChoice): Testable  $send
     * @param  Closure(Project): TChoice  $choice
     */
    private function onlyFromHere(DefaultRole $role, string $table, Closure $send, Closure $choice): void
    {
        $other = $choice($this->elsewhere);
        $own = $choice($this->here);
        Livewire::actingAs($this->memberOf($this->here, $role));

        $this->refuses($table, fn () => $send($other));

        $before = DB::table($table)->count();
        $send($own)->assertHasNoErrors();
        $this->assertGreaterThan($before, DB::table($table)->count(), 'The choice of the own project must be accepted.');
    }

    /**
     * @param  Closure(): Testable  $send
     */
    private function refuses(string $table, Closure $send): void
    {
        $before = DB::table($table)->count();

        try {
            $send();
        } catch (AuthorizationException|BusinessRuleViolation|ModelNotFoundException|ValidationException) {
            // The page turns these into a message, or into "not found".
        }

        $this->assertSame($before, DB::table($table)->count(), 'A choice of another project was accepted.');
    }

    private function storeWithCement(Project $project): Warehouse
    {
        $document = app(RecordStockDocument::class)->handle($this->owner, $project, StockDocumentType::Opening, [
            'warehouse_id' => null, 'destination_warehouse_id' => null, 'occurred_on' => today()->toDateString(), 'work_area' => null, 'received_by' => null, 'reason' => null,
        ], [['item_id' => $this->cement->id, 'unit_id' => $this->cement->unit_id, 'quantity' => '50', 'unit_price' => '66000', 'notes' => null]]);

        return Warehouse::query()->findOrFail($document->warehouse_id);
    }

    private function worker(Project $project): Worker
    {
        $worker = app(SaveWorker::class)->register($this->owner, [
            'name' => fake()->unique()->name(), 'class' => WorkerClass::External->value, 'phone' => null, 'notes' => null,
            'position_id' => Position::query()->firstOrCreate(['name' => 'Tukang batu'])->id,
        ], $project, today()->subDay(), null, null, '150000');
        app(RecordAttendance::class)->handle($this->owner, $project, today(), [
            new AttendanceChange($worker->id, null, new AttendanceEntry(AttendanceStatus::Present, '08:00', '16:00')),
        ]);

        return $worker;
    }

    private function unit(Project $project): EquipmentUnit
    {
        $mixer = Item::factory()->create(['tracking' => ItemTracking::Unit]);
        app(RegisterUnits::class)->handle($this->owner, $project, [
            'item_id' => $mixer->id, 'moved_on' => today(), 'condition' => UnitCondition::Good, 'description' => null, 'notes' => null, 'acquisition_cost' => null,
        ], [null]);

        return EquipmentUnit::query()->whereBelongsTo($mixer)->sole();
    }

    /**
     * @return array<string, string>
     */
    private function line(string $quantity): array
    {
        return ['item_id' => (string) $this->cement->id, 'unit_id' => (string) $this->cement->unit_id, 'quantity' => $quantity, 'unit_price' => '', 'notes' => ''];
    }

    /**
     * @param  array{choice: string}  $choice
     */
    private function buy(Warehouse $store, array $choice): Testable
    {
        return Livewire::test(DirectPurchaseForm::class, ['project' => $this->here])
            ->set(['vendor_id' => (string) Vendor::factory()->create()->id, 'warehouse_id' => (string) $store->id, 'file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\n%%EOF")])
            ->set('lines', [[...$choice, 'unit_id' => (string) $this->cement->unit_id, 'quantity' => '1', 'unit_price' => '66000', 'discount_rate' => '0']])
            ->call('save');
    }
}
