<?php

namespace Tests\Feature\Core\Costing;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\Models\Item;
use App\Core\Costing\Actions\CalculatePrices;
use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Costing\Models\ChargeCalculation;
use App\Core\Costing\Models\ChargeEntry;
use App\Core\Costing\Models\CostEntry;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClientPriceTest extends TestCase
{
    private Project $project;

    private User $finance;

    private Item $cement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);
        $this->cement = Item::factory()->create();
    }

    private function margin(string $percent, string $from = '2026-01-01', ?Project $project = null): void
    {
        PricingRule::query()->create(['project_id' => $project?->id, 'module' => 'material', 'method' => PricingMethod::Percentage, 'value' => $percent, 'effective_from' => $from]);
    }

    private function cost(string $quantity, string $total, string $on = '2026-06-10', bool $isChargeable = true, ?CostEntry $reverses = null, ?Project $project = null): CostEntry
    {
        $project ??= $this->project;
        app(CostRecorder::class)->record($this->finance, $project, 'material', $project, CarbonImmutable::parse($on), [
            new CostLine($this->cement->name, $quantity, $total, $this->cement->id, $isChargeable, $reverses?->id),
        ]);

        return CostEntry::query()->latest('id')->firstOrFail();
    }

    private function june(): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
    }

    /**
     * @return list<array{string, string, string}>
     */
    private function prices(): array
    {
        return array_values(ChargeEntry::query()->current()->oldest('id')->get()->map(fn (ChargeEntry $charge): array => [$charge->quantity, $charge->unit_price, $charge->total_price])->all());
    }

    public function test_a_cost_receives_its_client_price_at_once(): void
    {
        $this->margin('10');

        $cost = $this->cost('3', '100');

        $this->assertSame([['3.0000', '36.67', '110.01']], $this->prices());
        $calculation = ChargeCalculation::query()->firstOrFail();
        $this->assertSame([$cost->id, PricingMethod::Percentage, '10.0000'], [$calculation->cost_entry_id, $calculation->applied_method, $calculation->applied_value]);
    }

    public function test_without_a_margin_there_is_no_price_instead_of_a_price_equal_to_the_cost(): void
    {
        $this->margin('10', from: '2026-06-11');

        $this->cost('3', '100', on: '2026-06-10');

        $this->assertSame([], $this->prices());
    }

    public function test_costs_that_the_company_carries_are_never_charged(): void
    {
        $this->margin('10');

        $this->cost('3', '100', isChargeable: false);

        $this->assertSame([], $this->prices());
        $this->assertSame(0, app(CalculatePrices::class)->missing($this->finance, $this->project, ['material'], $this->june()));
    }

    public function test_a_company_margin_does_not_apply_to_self_managed_government_work(): void
    {
        $this->margin('10');
        $government = Project::factory()->withModules()->create(['contract_context' => ContractContext::GovernmentSelfManaged]);

        $this->cost('3', '100', project: $government);
        $this->assertSame([], $this->prices());

        $this->margin('5', project: $government);
        $this->cost('1', '100', project: $government);
        $this->assertSame([['1.0000', '105.00', '105.00']], $this->prices());
    }

    public function test_what_comes_back_is_credited_at_the_price_it_was_charged_at(): void
    {
        $this->margin('10');
        $issue = $this->cost('10', '1000');
        $this->margin('50', from: '2026-06-11');

        $this->cost('-4', '-400', on: '2026-06-12', reverses: $issue);

        $this->assertSame([['10.0000', '110.00', '1100.00'], ['-4.0000', '110.00', '-440.00']], $this->prices());
    }

    public function test_returning_everything_in_parts_leaves_no_rounding_behind(): void
    {
        $this->margin('0.5');
        $issue = $this->cost('0.75', '1');

        foreach (['-0.25', '-0.25', '-0.25'] as $part) {
            $this->cost($part, '-0.33', reverses: $issue);
        }

        $this->assertEqualsWithDelta(0, (float) ChargeEntry::query()->sum('total_price'), 0.0001);
    }

    public function test_the_table_for_clients_holds_no_way_back_to_the_cost(): void
    {
        $columns = DB::getSchemaBuilder()->getColumnListing('charge_entries');

        $this->assertEqualsCanonicalizing(['id', 'project_id', 'module', 'item_id', 'description', 'occurred_on', 'quantity', 'unit_price', 'total_price', 'replaced_at', 'created_at'], $columns);
    }

    public function test_missing_prices_are_calculated_after_the_margin_is_set(): void
    {
        $issue = $this->cost('10', '1000');
        $this->cost('-10', '-1000', on: '2026-07-05', reverses: $issue);
        $this->margin('20', from: '2026-06-01');
        $calculate = app(CalculatePrices::class);

        $this->assertSame(1, $calculate->missing($this->finance, $this->project, ['material'], $this->june()));
        $this->assertSame(0, $calculate->missing($this->finance, $this->project, ['material'], $this->june()));

        $this->assertSame([['10.0000', '120.00', '1200.00']], $this->prices());
        $entry = AuditLog::query()->where('action', 'calculated')->firstOrFail();
        $this->assertSame([['charge_total' => '0.00'], ['charge_total' => '1200.00'], 'client-prices.view'], [$entry->before, $entry->after, $entry->visible_with]);
    }

    public function test_a_return_in_a_later_period_brings_the_missing_price_of_the_issue_with_it(): void
    {
        $issue = $this->cost('10', '1000');
        $this->cost('-4', '-400', on: '2026-07-05', reverses: $issue);
        $this->margin('20', from: '2026-06-01');

        app(CalculatePrices::class)->missing($this->finance, $this->project, ['material'], new ReportFilter(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31')));

        $this->assertSame([['10.0000', '120.00', '1200.00'], ['-4.0000', '120.00', '-480.00']], $this->prices());
    }

    public function test_calculating_again_replaces_prices_and_those_of_later_returns_but_keeps_the_old_ones(): void
    {
        $this->margin('10');
        $issue = $this->cost('10', '1000');
        $return = $this->cost('-4', '-400', on: '2026-07-05', reverses: $issue);
        $this->cost('4', '400', on: '2026-07-06', reverses: $return);
        $this->cost('1', '100', on: '2026-07-07');
        PricingRule::query()->update(['value' => '30']);

        $this->assertSame([['10.0000', '110.00', '1100.00'], ['-4.0000', '110.00', '-440.00'], ['4.0000', '110.00', '440.00'], ['1.0000', '110.00', '110.00']], $this->prices(), 'A changed margin must not change a price by itself.');

        $this->assertSame(3, app(CalculatePrices::class)->again($this->finance, $this->project, ['material'], $this->june()));

        $this->assertSame([['1.0000', '110.00', '110.00'], ['10.0000', '130.00', '1300.00'], ['-4.0000', '130.00', '-520.00'], ['4.0000', '130.00', '520.00']], $this->prices());
        $this->assertSame(3, ChargeEntry::query()->whereNotNull('replaced_at')->count());
    }

    public function test_only_those_who_manage_client_prices_may_calculate_them(): void
    {
        $this->expectException(AuthorizationException::class);

        app(CalculatePrices::class)->missing($this->memberOf($this->project, DefaultRole::ProjectManager), $this->project, ['material'], $this->june());
    }
}
