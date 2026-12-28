<?php

namespace Tests\Feature\Integration;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Approvable;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Costing\Actions\CalculatePrices;
use App\Core\Costing\CostSources;
use App\Core\Pricing\Actions\SetPricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Pricing\PricingTarget;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Models\User;
use App\Modules\Equipment\Actions\ChargeRental;
use App\Modules\Equipment\Actions\ReceiveRental;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\Actions\RegisterUnits;
use App\Modules\Equipment\Actions\SaveRental;
use App\Modules\Equipment\Actions\SetEquipmentRate;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UsageChange;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageState;
use App\Modules\Inventory\Actions\RecordReturn;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Actions\SaveOrder;
use App\Modules\Logistics\Actions\SettleOrder;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\PaymentMethod;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\Actions\SavePurchaseOrder;
use App\Modules\Procurement\Actions\SaveRequisition;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Workforce\Actions\ChangeOvertime;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\OpenPayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\Actions\PlanOvertime;
use App\Modules\Workforce\Actions\RecordAttendance;
use App\Modules\Workforce\Actions\RecordOvertimeHours;
use App\Modules\Workforce\Actions\RequestCashAdvance;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\CashAdvanceData;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\Queries\Payslips;
use App\Modules\Workforce\WorkerClass;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * June 2026 of one project in which every module takes part, each step by the person whose work it is.
 * The amounts are small enough to add up by hand:
 *
 *                                                     cost        margin   price for the client
 * Cement         70 issued, 10 back, at Rp66.000      3.960.000     10%      4.356.000
 * Cement         2 bags broken                          132.000       -      carried by the company
 * Mason          6 days at Rp150.000                    900.000     20%      1.080.000
 * Mason          2 hours of overtime                     75.867     20%         91.040,40
 * Foreman        5,5 days at Rp230.000                1.265.000     20%      1.518.000
 * Own mixer      2 days at Rp175.000                    350.000     15%        402.500
 * Excavator      3 days at Rp1.000.000 plus 11%       3.330.000     15%      3.829.500
 * Excavator      delivery at Rp500.000 plus 11%         555.000     15%        638.250
 * Soil           9 of 10 trips at Rp400.000           3.600.000   12,5%      4.050.000
 *
 * Overtime: 1/173 of 25 daily wages is Rp21.676,30, once at 1,5 and once at 2.
 */
trait RunsProjectMonth
{
    private Project $project;

    /** @var array<string, User> */
    private array $staff = [];

    private Item $cement;

    private Item $vibrator;

    private Vendor $hardware;

    private Vendor $carrier;

    private Worker $mason;

    private Worker $foreman;

    private Requisition $requisition;

    private PayrollPeriod $payroll;

    private TransportOrder $transport;

    private function runMonth(): void
    {
        Storage::fake('local');
        $this->on(1);
        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Dua Lantai']);

        foreach ([
            'supervisor' => DefaultRole::SiteSupervisor, 'manager' => DefaultRole::ProjectManager, 'buyer' => DefaultRole::ProcurementOfficer,
            'finance' => DefaultRole::FinanceOfficer, 'keeper' => DefaultRole::WarehouseOfficer,
            'mechanic' => DefaultRole::EquipmentOfficer, 'dispatcher' => DefaultRole::LogisticsOfficer,
        ] as $name => $role) {
            $this->staff[$name] = $this->memberOf($this->project, $role);
        }

        $this->staff['clerk'] = $this->userWithRole(DefaultRole::WorkforceAdministrator);
        $this->staff['owner'] = $this->userWithRole(DefaultRole::SuperAdministrator);

        foreach (['material' => '10', 'workforce' => '20', 'equipment' => '15', 'logistics' => '12.5'] as $module => $margin) {
            app(SetPricingRule::class)->handle($this->staff['owner'], null, PricingTarget::module($module), PricingMethod::Percentage, $margin, Carbon::parse('2026-01-01'));
        }

        $this->hardware = Vendor::factory()->create(['name' => 'TB Sumber Rahasia']);
        $this->carrier = Vendor::factory()->create(['name' => 'PT Truk Rahasia']);
        $this->buyAndUseMaterial();
        $this->employCrew();
        $this->useEquipment();
        $this->moveSoil();

        $this->on(30);
        app(CalculatePrices::class)->missing($this->staff['finance'], $this->project, app(CostSources::class)->keys(), $this->june());
    }

    private function on(int $day, string $time = '10:00'): void
    {
        $this->travelTo(sprintf('2026-06-%02d %s', $day, $time));
    }

    private function june(): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
    }

    private function approve(Model&Approvable $subject, string ...$approvers): void
    {
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $subject)->latest('id')->firstOrFail();

        foreach (array_values($approvers) as $index => $approver) {
            app(DecideApproval::class)->approve($this->staff[$approver], $request->id, $index + 1);
        }
    }

    /**
     * One order for cement, which goes to the store, and a vibrator, which becomes a unit of the company.
     */
    private function buyAndUseMaterial(): void
    {
        $this->cement = Item::factory()->create(['name' => 'Semen Portland', 'code' => 'MAT-0001']);
        $this->vibrator = Item::factory()->create(['name' => 'Vibrator Beton', 'code' => 'ALT-0001', 'tracking' => ItemTracking::Unit]);

        $this->on(2);
        $this->requisition = $this->request([$this->cement->id => '100', $this->vibrator->id => '1']);
        $this->on(3);
        $order = $this->order($this->requisition, [$this->cement->id => '66000', $this->vibrator->id => '4200000']);

        $this->on(5);
        $this->receive($order);

        $this->on(8);
        $issue = $this->stock(StockDocumentType::Issue, '70', ['work_area' => 'Kolom lantai 1', 'received_by' => 'Mandor']);
        $this->on(9);
        app(RecordReturn::class)->handle($this->staff['keeper'], $issue, '2026-06-09', [$issue->items()->sole()->id => '10'], null);
        $this->on(10);
        $this->approve($this->stock(StockDocumentType::Adjustment, '38', ['reason' => 'Dua sak kena air hujan']), 'manager');
    }

    /**
     * @param  array<int, string>  $quantities  by item
     */
    private function request(array $quantities): Requisition
    {
        $items = Item::query()->findMany(array_keys($quantities));
        $requisition = app(SaveRequisition::class)->handle($this->staff['supervisor'], $this->project, null, [
            'purpose' => 'Pengecoran kolom', 'needed_on' => today()->addDays(4)->toDateString(), 'notes' => null,
        ], array_values($items->map(fn (Item $item): array => ['item_id' => $item->id, 'unit_id' => $item->unit_id, 'quantity' => $quantities[$item->id], 'notes' => null])->all()), submit: true);
        $this->approve($requisition, 'manager');

        return $requisition->refresh();
    }

    /**
     * @param  array<int, string>  $prices  by item
     */
    private function order(Requisition $requisition, array $prices): PurchaseOrder
    {
        $order = app(SavePurchaseOrder::class)->handle($this->staff['buyer'], $this->project, null, [
            'vendor_id' => $this->hardware->id, 'ordered_on' => today()->toDateString(), 'delivery_on' => null,
            'delivery_address' => null, 'terms' => null, 'tax_mode' => TaxMode::None, 'discount_amount' => '0',
        ], array_values($requisition->items()->orderBy('id')->get()->map(fn (RequisitionItem $line): array => [
            'requisition_item_id' => $line->id, 'unit_id' => $line->unit_id, 'quantity' => $line->quantity,
            'unit_price' => $prices[$line->item_id], 'discount_rate' => '0', 'notes' => null,
        ])->all()), submit: true);
        $this->approve($order, 'manager', 'finance');

        return $order->refresh();
    }

    private function receive(PurchaseOrder $order): void
    {
        app(SaveGoodsReceipt::class)->handle($this->staff['keeper'], $order, null, [
            'warehouse_id' => null, 'received_on' => today()->toDateString(), 'delivery_note_number' => 'SJ-77', 'notes' => null,
        ], array_values($order->items()->orderBy('id')->get()->map(fn ($line): array => [
            'purchase_order_item_id' => $line->id, 'quantity' => $line->quantity, 'rejected_quantity' => '0', 'rejection_reason' => null,
        ])->all()), UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\n%%EOF"), finalize: true);
    }

    /**
     * @param  array<string, string>  $details
     */
    private function stock(StockDocumentType $type, string $quantity, array $details): StockDocument
    {
        return app(RecordStockDocument::class)->handle($this->staff['keeper'], $this->project, $type, [
            'warehouse_id' => null, 'destination_warehouse_id' => null, 'occurred_on' => today()->toDateString(),
            'work_area' => null, 'received_by' => null, 'reason' => null, ...$details,
        ], [['item_id' => $this->cement->id, 'unit_id' => $this->cement->unit_id, 'quantity' => $quantity, 'notes' => null]]);
    }

    /**
     * One week, Monday 15 until Saturday 20 June.
     */
    private function employCrew(): void
    {
        $this->on(12);
        $this->mason = $this->worker('Budi Santoso', WorkerClass::External, 'Tukang batu', '150000');
        $this->foreman = $this->worker('Andi Wijaya', WorkerClass::Internal, 'Mandor', '230000');

        foreach (range(15, 20) as $day) {
            $this->on($day, '17:10');
            $this->attend($day === 18
                ? new AttendanceEntry(AttendanceStatus::HalfDay, '07:00', '12:00')
                : new AttendanceEntry(AttendanceStatus::Present, '07:00', '17:00'));

            if ($day === 17) {
                $this->overtime();
                $this->cashAdvance();
            }
        }

        $this->on(20, '18:30');
        $this->payroll = $this->payWages(today());
        app(PayPayslips::class)->handle($this->staff['finance'], $this->payroll, array_values($this->payroll->payslips()->pluck('id')->all()), today());
    }

    private function attend(AttendanceEntry $foreman): void
    {
        app(RecordAttendance::class)->handle($this->staff['supervisor'], $this->project, today(), [
            new AttendanceChange($this->mason->id, null, new AttendanceEntry(AttendanceStatus::Present, '08:00', '16:00')),
            new AttendanceChange($this->foreman->id, null, $foreman),
        ]);
    }

    private function payWages(Carbon $lastDay): PayrollPeriod
    {
        $period = app(OpenPayroll::class)->handle($this->staff['clerk'], $this->project, $lastDay);
        app(ChangePayroll::class)->submit($this->staff['clerk'], $period, app(Payslips::class)->of($period->refresh())->fingerprint());
        $this->approve($period, 'manager', 'finance');

        return $period->refresh();
    }

    private function worker(string $name, WorkerClass $class, string $position, string $dailyRate): Worker
    {
        return app(SaveWorker::class)->register($this->staff['clerk'], [
            'name' => $name, 'class' => $class->value, 'phone' => null, 'notes' => null,
            'position_id' => Position::query()->firstOrCreate(['name' => $position])->id,
        ], $this->project, today(), null, null, $dailyRate);
    }

    private function overtime(): void
    {
        $overtime = app(PlanOvertime::class)->pick($this->staff['supervisor'], $this->project, today(), new OvertimePlan('Cor kolom', '18:00'), [$this->mason->id]);
        app(ChangeOvertime::class)->accept($this->staff['supervisor'], $overtime);
        app(ChangeOvertime::class)->submit($this->staff['supervisor'], $overtime);
        $this->approve($overtime, 'manager');
        $this->on(17, '18:10');
        app(RecordOvertimeHours::class)->handle($this->staff['supervisor'], $overtime, [$overtime->candidates()->sole()->id => '18:00']);
    }

    private function cashAdvance(): void
    {
        $advance = app(RequestCashAdvance::class)->handle($this->staff['clerk'], $this->project, new CashAdvanceData($this->mason->id, '200000', 'Biaya sekolah', today()));
        $this->approve($advance, 'manager');
        app(SettleCashAdvance::class)->pay($this->staff['finance'], $this->project, [$advance->id], today());
    }

    /**
     * A mixer from the store of the company that works two days, and an excavator that is rented three.
     */
    private function useEquipment(): void
    {
        $this->on(21);
        $mixer = Item::factory()->create(['name' => 'Molen Beton', 'tracking' => ItemTracking::Unit]);
        app(RegisterUnits::class)->handle($this->staff['owner'], null, [
            'item_id' => $mixer->id, 'moved_on' => today(), 'condition' => UnitCondition::Good, 'description' => null, 'notes' => null, 'acquisition_cost' => '16500000',
        ], ['MOL-1']);
        app(SetEquipmentRate::class)->handle($this->staff['owner'], $mixer, '175000', RateBasis::Day, today());
        $unit = EquipmentUnit::query()->whereBelongsTo($mixer)->sole();
        app(RecordMovement::class)->handle($this->staff['owner'], MovementType::Transfer, null, [
            'moved_on' => today(), 'to_project_id' => $this->project->id, 'handed_by' => 'Gudang', 'received_by' => 'Pengawas',
        ], [['unit_id' => $unit->id, 'condition' => UnitCondition::Good, 'notes' => null]]);

        $excavator = Item::factory()->create(['name' => 'Ekskavator PC200', 'tracking' => ItemTracking::Unit]);
        $rental = app(SaveRental::class)->handle($this->staff['buyer'], $this->project, null, [
            'vendor_id' => Vendor::factory()->create(['name' => 'CV Alat Rahasia'])->id, 'starts_on' => today()->addDay(), 'ends_on' => today()->addDays(3),
            'delivery_address' => null, 'terms' => null, 'mobilization_cost' => '500000', 'tax_mode' => TaxMode::Exclusive,
        ], [['requisition_item_id' => null, 'item_id' => $excavator->id, 'quantity' => 1, 'duration' => '3', 'rate' => '1000000', 'rate_basis' => RateBasis::Day, 'notes' => null]], submit: true);
        $this->approve($rental, 'manager', 'finance');

        $this->on(22);
        app(ReceiveRental::class)->handle($this->staff['supervisor'], $rental, ['moved_on' => today(), 'handed_by' => 'Sopir', 'received_by' => 'Pengawas', 'notes' => null],
            [['line_id' => $rental->items()->sole()->id, 'serial_number' => null, 'condition' => UnitCondition::Good]]);
        $rented = EquipmentUnit::query()->whereBelongsTo($excavator)->sole();

        foreach ([22 => UsageState::Used, 23 => UsageState::Idle, 24 => UsageState::Used] as $day => $state) {
            $this->on($day, '17:00');
            app(RecordUsage::class)->handle($this->staff['supervisor'], $this->project, today(), [
                new UsageChange($unit->id, null, new UsageEntry($state)),
                new UsageChange($rented->id, null, new UsageEntry(UsageState::Used)),
            ]);
        }

        app(RecordMovement::class)->handle($this->staff['supervisor'], MovementType::ReturnToVendor, $this->project, ['moved_on' => today(), 'notes' => 'Selesai'], [['unit_id' => $rented->id, 'condition' => UnitCondition::Good, 'notes' => null]]);
        app(ChargeRental::class)->handle($this->staff['finance'], $rental->items()->sole(), today(), '3', null);
    }

    private function moveSoil(): void
    {
        $this->on(25);
        $this->transport = app(SaveOrder::class)->handle($this->staff['dispatcher'], $this->project, null, [
            'transport_type_id' => TransportType::query()->where('name', 'Buang tanah')->sole()->id, 'vendor_id' => $this->carrier->id,
            'origin' => 'Galian basemen', 'destination' => 'Lahan Pak Haji', 'transported_on' => today(), 'vehicle_number' => null,
            'responsible_name' => 'Pak Slamet', 'purchase_order_reference' => null, 'notes' => null,
        ], [['description' => 'Tanah galian', 'unit_id' => Unit::query()->where('symbol', 'rit')->sole()->id, 'quantity' => '10', 'rate' => '400000']], submit: true);
        $this->approve($this->transport, 'manager', 'finance');
        app(CompleteOrder::class)->handle($this->staff['supervisor'], $this->transport, today(), [$this->transport->lines()->sole()->id => '9'], 'B 9123 KL', 'Hujan sore');
        app(SettleOrder::class)->pay($this->staff['finance'], $this->transport->refresh(), '2000000', today(), PaymentMethod::Transfer, null);
    }
}
