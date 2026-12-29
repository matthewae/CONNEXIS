<?php

namespace Tests\Feature\Integration;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Actions\SetItemPrice;
use App\Core\Catalog\Models\Item;
use App\Core\Costing\Actions\CalculatePrices;
use App\Core\Costing\CostSources;
use App\Core\Costing\CostTotals;
use App\Core\Costing\Models\CostEntry;
use App\Core\Costing\ProjectCostReport;
use App\Core\Costing\ProjectCosts;
use App\Core\Pricing\Actions\SetPricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Pricing\PricingTarget;
use App\Core\Reporting\ReportCatalog;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Core\Settings\Actions\ChangeSetting;
use App\Modules\Equipment\Actions\CancelMovement;
use App\Modules\Equipment\Actions\ChargeRental;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\Actions\SetEquipmentRate;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRentalCharge;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\Reports\EquipmentRecapReport;
use App\Modules\Equipment\UnitStatus;
use App\Modules\Equipment\UsageChange;
use App\Modules\Inventory\Actions\CancelStockDocument;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Reports\TransportRecapReport;
use App\Modules\Material\Reports\MaterialUsageReport;
use App\Modules\Procurement\Actions\CancelGoodsReceipt;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\RequisitionStatus;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\Actions\SetWorkerRate;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Reports\PayrollReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\ReadsPdf;
use Tests\TestCase;

class ProjectMonthTest extends TestCase
{
    use ReadsPdf, RunsProjectMonth;

    /** Cost that the client pays for, cost that the company carries, and the price for the client. */
    private const PER_MODULE = [
        'material' => ['3960000.00', '132000.00', '4356000.00'],
        'workforce' => ['2240867.00', '0.00', '2689040.40'],
        'equipment' => ['4235000.00', '0.00', '4870250.00'],
        'logistics' => ['3600000.00', '0.00', '4050000.00'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->runMonth();
    }

    /**
     * @return array{string, string, string}
     */
    private function amounts(CostTotals $totals): array
    {
        return array_map(fn ($amount): string => (string) $amount->toScale(2), [$totals->charged, $totals->carried, $totals->price]);
    }

    /**
     * @param  iterable<array-key, array<string, mixed>|object>  $rows
     */
    private function sum(iterable $rows, string ...$columns): string
    {
        return number_format(collect($rows)->sum(fn (array|object $row): float => array_sum(array_map(fn (string $column): float => (float) data_get($row, $column), $columns))), 2, '.', '');
    }

    public function test_the_recap_of_all_costs_says_what_was_added_up_by_hand(): void
    {
        $content = app(ProjectCostReport::class)->internal($this->staff['finance'], $this->project, $this->june())->data;
        $names = app(CostSources::class);

        $this->assertSame([], $content['gaps']);
        $this->assertSame(
            array_combine(array_map($names->nameOf(...), array_keys(self::PER_MODULE)), self::PER_MODULE),
            array_combine(array_column($content['sections'], 'name'), array_map(fn (array $section): array => $this->amounts($section['totals']), $content['sections'])),
        );
        $this->assertSame(['14035867.00', '132000.00', '15965290.40'], $this->amounts($content['totals']));
        $this->assertSame('1797423.40', (string) $content['totals']->difference()?->toScale(2));
    }

    public function test_every_line_of_the_recap_has_the_volume_and_price_of_its_own_transaction(): void
    {
        $rows = collect(app(ProjectCostReport::class)->external($this->project, $this->june())->data['sections'])->flatMap(fn (array $section) => $section['rows']);

        $this->assertEqualsCanonicalizing([
            ['Semen Portland', 60.0, 4356000.0],
            ['Tukang batu', 6.0, 1080000.0],
            ['Tukang batu', 2.0, 91040.4],
            ['Mandor', 5.5, 1518000.0],
            ['Molen Beton', 2.0, 402500.0],
            ['Ekskavator PC200', 3.0, 3829500.0],
            ['Mobilisasi alat', 1.0, 638250.0],
            ['Tanah galian', 9.0, 4050000.0],
        ], $rows->map(fn (array $row): array => [$row['name'], (float) $row['quantity'], (float) $row['total_price']])->all());
    }

    public function test_both_versions_give_the_same_volumes(): void
    {
        $report = app(ProjectCostReport::class);
        $volumes = fn (array $sections): array => collect($sections)->flatMap(fn (array $section) => $section['rows'])
            ->where('is_chargeable', true)->map(fn (array $row): array => [$row['name'], $row['unit'], (float) $row['quantity']])->values()->all();

        $this->assertSame(
            $volumes($report->external($this->project, $this->june())->data['sections']),
            $volumes($report->internal($this->staff['finance'], $this->project, $this->june())->data['sections']),
        );
    }

    public function test_the_recap_of_every_module_ends_with_the_same_amounts(): void
    {
        $finance = $this->staff['finance'];
        $material = app(MaterialUsageReport::class);
        $equipment = app(EquipmentRecapReport::class);
        $transport = app(TransportRecapReport::class);
        $usage = $material->internal($finance, $this->project, $this->june())->data;

        $this->assertSame(self::PER_MODULE['material'], [$this->sum($usage['charged'], 'total_cost'), $this->sum($usage['carried'], 'total_cost'), $this->sum($usage['charged'], 'total_price')]);
        $this->assertSame(self::PER_MODULE['material'][2], $this->sum($material->external($this->project, $this->june())->data['rows'], 'total_price'));

        $this->assertSame(self::PER_MODULE['equipment'][0], $this->sum($equipment->internal($finance, $this->project, $this->june())->data['costs'], 'total_cost'));
        $this->assertSame(self::PER_MODULE['equipment'][2], $this->sum($equipment->external($this->project, $this->june())->data['prices'], 'total_price'));

        $this->assertSame(self::PER_MODULE['logistics'][0], $this->sum($transport->internal($finance, $this->project, $this->june())->data['orders'], 'actual_total'));
        $this->assertSame(self::PER_MODULE['logistics'][2], $this->sum($transport->external($this->project, $this->june())->data['prices'], 'total_price'));

        $payslips = app(PayrollReport::class)->internal($finance, $this->project, $this->june())->data['all']->payslips;
        $this->assertSame(self::PER_MODULE['workforce'][0], $this->sum($payslips, 'attendance_earnings', 'overtime_earnings'));
        $this->assertSame(['200000.00', '2040867.00'], [$this->sum($payslips, 'cash_advance_deduction'), $this->sum($payslips, 'net_pay')], 'A cash advance changes what is paid, never what the work costs.');
        $this->assertSame('0.00', (string) CashAdvance::query()->sole()->outstanding());
    }

    public function test_excel_adds_up_to_the_same_amounts_as_the_pdf(): void
    {
        $finance = $this->staff['finance'];
        $sheet = collect(app(ProjectCostReport::class)->sheet($finance, $this->project, $this->june())->rows);

        $this->assertSame(['14167867.00', '15965290.40'], [$this->sum($sheet, 'total_cost'), $this->sum($sheet, 'total_price')]);
        $this->assertSame('132000.00', $this->sum($sheet->where('carried_by', 'Perusahaan'), 'total_cost'));

        foreach (['4092000.00' => MaterialUsageReport::class, '4235000.00' => EquipmentRecapReport::class] as $cost => $report) {
            $this->assertSame($cost, $this->sum(app($report)->sheet($finance, $this->project, $this->june())->rows, 'total_cost'));
        }

        $this->assertSame(self::PER_MODULE['logistics'][0], $this->sum(app(TransportRecapReport::class)->sheet($finance, $this->project, $this->june())->rows, 'total'));
    }

    /**
     * The limit on the size of an Excel file only works when every report counts what it is going to write.
     */
    public function test_every_report_counts_the_rows_it_writes_to_excel(): void
    {
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
        $reports = app(ReportCatalog::class)->for($administrator, $this->project);
        $written = [];

        foreach ($reports as $key => $report) {
            $written[$key] = collect($report->sheet($administrator, $this->project, $this->june())->rows)->count();

            $this->assertGreaterThanOrEqual($written[$key], $report->countSheetRows($this->project, $this->june()), $key);
        }

        $this->assertCount(10, array_filter($written));
    }

    public function test_one_purchase_fills_the_store_and_the_list_of_equipment(): void
    {
        $this->assertSame(RequisitionStatus::Completed, $this->requisition->refresh()->status);
        $this->assertSame(['38.0000', $this->cement->id], [StockBalance::query()->sole()->quantity, StockBalance::query()->sole()->item_id]);

        $unit = EquipmentUnit::query()->whereBelongsTo($this->vibrator)->sole();
        $this->assertSame([$this->project->id, Ownership::Owned, '4200000.00'], [$unit->project_id, $unit->ownership, $unit->acquisition_cost]);
        $this->assertSame(0, CostEntry::query()->where('item_id', $this->vibrator->id)->count(), 'Equipment stays with the company, so its price is no cost of the project.');
    }

    /**
     * New margins, rates, and settings, even with a date in the past, belong to work that still has to come.
     */
    public function test_nothing_that_is_changed_afterwards_changes_the_month(): void
    {
        $owner = $this->staff['owner'];
        $pdf = fn (): string => $this->textOf(app(ReportPrinter::class)->print($owner, app(ProjectCostReport::class), ReportVersion::Internal, $this->project, $this->june()));
        $before = $pdf();
        $entries = CostEntry::query()->orderBy('id')->get()->toArray();

        foreach (array_keys(self::PER_MODULE) as $module) {
            app(SetPricingRule::class)->handle($owner, null, PricingTarget::module($module), PricingMethod::Percentage, '50', Carbon::parse('2026-06-01'));
        }

        app(SetItemPrice::class)->handle($owner, $this->cement, '99000', today());
        app(SetWorkerRate::class)->handle($owner, $this->mason, '300000', today());
        app(SetEquipmentRate::class)->handle($owner, Item::query()->where('name', 'Molen Beton')->sole(), '999000', RateBasis::Day, today());
        app(ChangeSetting::class)->handle($owner, 'workforce.overtime.pay', null, 'fixed', today());

        $this->assertSame($entries, CostEntry::query()->orderBy('id')->get()->toArray());
        $this->assertSame($before, $pdf());

        app(CalculatePrices::class)->again($this->staff['finance'], $this->project, app(CostSources::class)->keys(), $this->june());

        $this->assertSame(['14035867.00', '132000.00', '21053800.50'], $this->amounts(app(ProjectCostReport::class)->internal($owner, $this->project, $this->june())->data['totals']), 'Only someone who asks for it gets prices with the new margin.');
    }

    /**
     * The wages are taken back on 1 July and paid anew for the same week, now with a higher rate.
     */
    public function test_a_week_that_is_calculated_again_in_the_next_month_counts_once(): void
    {
        $finance = $this->staff['finance'];
        $this->travelTo('2026-07-01 09:00');

        foreach ($this->payroll->payslips()->pluck('id') as $payslipId) {
            app(PayPayslips::class)->undo($finance, $this->payroll, $payslipId, 'Tarif salah');
        }

        app(ChangePayroll::class)->cancel($finance, $this->payroll, 'Tarif salah');
        app(SetWorkerRate::class)->handle($this->staff['owner'], $this->foreman, '240000', Carbon::parse('2026-06-15'));
        $this->payWages(Carbon::parse('2026-06-20'));

        $july = new ReportFilter(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31'));
        $totals = fn (ReportFilter $filter): CostTotals => CostTotals::of(app(ProjectCosts::class)->totals([$this->project->id], $filter)->where('cost_entries.module', 'workforce')->get());

        // Five and a half days at Rp10.000 more than before.
        $this->assertSame(['2295867.00', '0.00', '2755040.40'], $this->amounts($totals($this->june())));
        $this->assertSame(['0.00', '0.00', '0.00'], $this->amounts($totals($july)));
    }

    /**
     * Nothing is deleted: every step is taken back by its own module, the latest first.
     */
    public function test_a_month_that_is_taken_back_leaves_no_cost_no_price_and_no_stock(): void
    {
        $manager = $this->staff['manager'];
        $finance = $this->staff['finance'];
        $recorded = CostEntry::query()->count();

        app(CompleteOrder::class)->reopen($manager, $this->transport->refresh(), 'Salah proyek');

        app(ChargeRental::class)->cancel($manager, EquipmentRentalCharge::query()->whereNotNull('equipment_rental_item_id')->sole(), 'Salah proyek');
        app(CancelMovement::class)->handle($manager, EquipmentMovement::query()->where('type', MovementType::ReturnToVendor)->sole(), 'Salah proyek');

        foreach (EquipmentUsage::query()->get()->groupBy(fn (EquipmentUsage $usage): string => $usage->used_on->toDateString()) as $day => $usages) {
            app(RecordUsage::class)->handle($manager, $this->project, Carbon::parse($day), array_values($usages->map(fn (EquipmentUsage $usage): UsageChange => new UsageChange($usage->equipment_unit_id, $usage->entry(), null))->all()));
        }

        app(CancelMovement::class)->handle($manager, EquipmentMovement::query()->where('type', MovementType::Register)->whereRelation('items.unit', 'ownership', Ownership::Rented)->sole(), 'Salah proyek');

        foreach ($this->payroll->payslips()->pluck('id') as $payslipId) {
            app(PayPayslips::class)->undo($finance, $this->payroll, $payslipId, 'Salah proyek');
        }

        app(ChangePayroll::class)->cancel($finance, $this->payroll, 'Salah proyek');

        foreach (StockDocument::query()->latest('id')->get() as $document) {
            app(CancelStockDocument::class)->handle($manager, $document, 'Salah proyek');
        }

        app(CancelGoodsReceipt::class)->handle($manager, GoodsReceipt::query()->sole(), 'Salah proyek');

        $this->assertSame(2 * $recorded, CostEntry::query()->count());
        $this->assertSame(['0.00', '0.00', '0.00'], $this->amounts(app(ProjectCostReport::class)->internal($finance, $this->project, $this->june())->data['totals']));
        $this->assertSame([], app(ProjectCostReport::class)->external($this->project, $this->june())->data['sections']);
        $this->assertSame('0.0000', StockBalance::query()->sole()->quantity);
        $this->assertSame('200000.00', (string) CashAdvance::query()->sole()->outstanding(), 'The worker has the money, so the debt is back.');
        $this->assertSame(RequisitionStatus::Purchasing, $this->requisition->refresh()->status);
        $this->assertSame(1, EquipmentUnit::query()->whereBelongsTo($this->project)->whereNot('status', UnitStatus::Cancelled)->count(), 'Only the mixer of the company is still there.');
    }
}
