<?php

namespace Tests\Feature\Core\Pricing;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Pricing\Actions\SetPricingRule;
use App\Core\Pricing\Livewire\MarginPage;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Pricing\PricingRules;
use App\Core\Pricing\PricingTarget;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PricingRulesTest extends TestCase
{
    private function rule(?Project $project, PricingTarget $target, ?string $percent, string $from = '2026-01-01'): PricingRule
    {
        return PricingRule::query()->create([
            'project_id' => $project?->id, ...$target->columns(),
            'method' => $percent === null ? null : PricingMethod::Percentage, 'value' => $percent, 'effective_from' => $from,
        ]);
    }

    private function resolve(?Project $project, ?Item $item = null, ?string $on = null): ?string
    {
        $rule = $this->app->make(PricingRules::class)->resolve($project, 'material', $item, $on === null ? null : Carbon::parse($on));

        return $rule?->describe();
    }

    public function test_the_most_specific_rule_wins(): void
    {
        $project = Project::factory()->create(['contract_context' => ContractContext::Private]);
        $item = Item::factory()->create();

        $this->assertNull($this->resolve($project, $item));

        foreach ([
            [null, PricingTarget::module('material'), '10'],
            [null, PricingTarget::category($item->category), '11'],
            [null, PricingTarget::item($item), '12'],
            [$project, PricingTarget::module('material'), '13'],
            [$project, PricingTarget::category($item->category), '14'],
            [$project, PricingTarget::item($item), '15'],
        ] as [$scope, $target, $percent]) {
            $this->rule($scope, $target, $percent);
            $this->assertSame("{$percent}%", $this->resolve($project, $item));
        }

        $this->assertSame('13%', $this->resolve($project, Item::factory()->create()));
        $this->assertSame('10%', $this->resolve(Project::factory()->create(['contract_context' => ContractContext::Private])));
    }

    public function test_a_company_margin_never_reaches_self_managed_government_work(): void
    {
        $project = Project::factory()->create(['contract_context' => ContractContext::GovernmentSelfManaged]);
        $this->rule(null, PricingTarget::module('material'), '15');

        $this->assertNull($this->resolve($project));

        $this->rule($project, PricingTarget::module('material'), '5');
        $this->assertSame('5%', $this->resolve($project));
    }

    public function test_a_rule_can_end_so_that_the_broader_one_applies_again(): void
    {
        $item = Item::factory()->create();
        $this->rule(null, PricingTarget::module('material'), '10');
        $this->rule(null, PricingTarget::item($item), '25', '2026-01-01');
        $this->rule(null, PricingTarget::item($item), null, '2026-06-01');

        $this->assertSame('25%', $this->resolve(null, $item, '2026-05-31'));
        $this->assertSame('10%', $this->resolve(null, $item, '2026-06-01'));
    }

    public function test_client_prices_are_calculated_without_rounding_errors(): void
    {
        $this->assertSame('115000.00', PricingMethod::Percentage->apply('100000', '15'));
        $this->assertSame('0.33', PricingMethod::Percentage->apply('0.30', '10'));
        $this->assertSame('1234567890123.46', PricingMethod::Percentage->apply('1234567890123.456', '0'));
        $this->assertSame('105000.00', PricingMethod::FixedMarkup->apply('100000', '5000'));
        $this->assertSame('120000.00', PricingMethod::FixedPrice->apply('100000', '120000'));
    }

    public function test_only_finance_and_administrators_change_margins(): void
    {
        $project = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);
        $set = $this->app->make(SetPricingRule::class);

        $set->handle($this->userWithRole(DefaultRole::FinanceOfficer), null, PricingTarget::module('material'), PricingMethod::Percentage, '15', today());
        $this->assertSame(1, PricingRule::query()->count());

        $this->expectException(AuthorizationException::class);
        $set->handle($manager, $project, PricingTarget::module('material'), PricingMethod::Percentage, '15', today());
    }

    public function test_a_fixed_price_is_only_for_one_item(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->app->make(SetPricingRule::class)->handle($this->userWithRole(DefaultRole::FinanceOfficer), null, PricingTarget::module('material'), PricingMethod::FixedPrice, '100', today());
    }

    public function test_margins_are_hidden_from_roles_without_client_prices(): void
    {
        $project = Project::factory()->create();

        foreach ([DefaultRole::ProcurementOfficer, DefaultRole::WarehouseOfficer, DefaultRole::SiteSupervisor, DefaultRole::WorkforceAdministrator] as $role) {
            $this->actingAs($this->userWithRole($role))->get('/pengaturan/margin')->assertForbidden();
            $this->actingAs($this->memberOf($project, $role))->get("/proyek/{$project->code}/pengaturan/margin")->assertForbidden();
        }

        $this->actingAs($this->memberOf($project, DefaultRole::ProjectManager))->get("/proyek/{$project->code}/pengaturan/margin")->assertOk()->assertDontSee('Tambah margin khusus');
    }

    public function test_the_company_margin_is_set_from_the_page_with_an_example(): void
    {
        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(MarginPage::class)
            ->call('edit', target: 'module:material')
            ->set('value', '12,5')->assertSee('Rp112.500')
            ->call('save')->assertHasNoErrors()->assertSee('12,5%');

        $this->assertDatabaseHas('pricing_rules', ['module' => 'material', 'project_id' => null, 'method' => 'percentage']);
    }

    public function test_a_special_margin_needs_a_valid_target(): void
    {
        $item = Item::factory()->create(['name' => 'Semen Portland']);

        Livewire::actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->test(MarginPage::class)
            ->call('edit')->set(['value' => '10'])->call('save')->assertHasErrors('target')
            ->set('target', 'item:999')->call('save')->assertHasErrors('target')
            ->set(['target' => "category:{$item->item_category_id}", 'method' => 'fixed_price'])->call('save')->assertHasErrors('method')
            ->set(['target' => "item:{$item->id}", 'method' => 'fixed_price', 'value' => '80.000'])->call('save')->assertHasNoErrors()
            ->assertSee('Rp80.000');
    }

    public function test_self_managed_work_asks_to_check_the_contract_first(): void
    {
        $project = Project::factory()->create(['contract_context' => ContractContext::GovernmentSelfManaged]);
        $this->actingAs($this->userWithRole(DefaultRole::FinanceOfficer));

        $page = Livewire::test(MarginPage::class, ['project' => $project])->assertSee('swakelola pemerintah')
            ->call('edit', target: 'module:material')->set('value', '10')->call('save')->assertHasErrors('confirmed');
        $this->assertSame(0, PricingRule::query()->count());

        $page->set('confirmed', true)->call('save')->assertHasNoErrors();
        $this->assertSame('10%', $this->resolve($project));
    }

    public function test_a_scheduled_margin_can_be_cancelled_but_not_one_in_effect(): void
    {
        $this->travelTo('2026-12-23 08:00');
        $current = $this->rule(null, PricingTarget::module('material'), '10');
        $scheduled = $this->rule(null, PricingTarget::module('material'), '20', '2027-01-01');

        Livewire::actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->test(MarginPage::class)
            ->assertSee('10%')->assertSee('20%')
            ->call('cancel', $current->id)->call('cancel', $scheduled->id)->assertDontSee('20%');

        $this->assertSame([$current->id], PricingRule::query()->pluck('id')->all());
    }
}
