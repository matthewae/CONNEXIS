<?php

namespace Tests\Feature\Core\Settings;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Actions\ChangeSetting;
use App\Core\Settings\Livewire\SettingsPage;
use App\Core\Settings\Models\Setting;
use App\Core\Settings\SettingCatalog;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    private function change(User $actor, string $key, ?Project $project, mixed $value, string $from): void
    {
        $this->app->make(ChangeSetting::class)->handle($actor, $key, $project, $value, Carbon::parse($from));
    }

    public function test_the_confirmed_business_rules_are_the_defaults(): void
    {
        $settings = $this->app->make(Settings::class);

        $this->assertSame(['from' => '07:00', 'until' => '17:00'], $settings->get('workforce.hours.internal'));
        $this->assertSame(['from' => '08:00', 'until' => '16:00'], $settings->get('workforce.hours.external'));
        $this->assertSame('18:00', $settings->get('workforce.overtime.latest_end'));
        $this->assertSame('30', $settings->get('workforce.cash_advance.deduction_cap'));
        $this->assertSame(3, $settings->get('workforce.cash_advance.payday'));
    }

    public function test_a_value_applies_from_its_date_and_leaves_earlier_dates_alone(): void
    {
        $this->travelTo('2026-12-23 08:00');
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $settings = $this->app->make(Settings::class);

        $this->change($administrator, 'workforce.cash_advance.deduction_cap', null, '25', '2027-01-01');

        $this->assertSame('30', $settings->get('workforce.cash_advance.deduction_cap'));
        $this->assertSame('30', $settings->get('workforce.cash_advance.deduction_cap', on: Carbon::parse('2026-12-31')));
        $this->assertSame('25', $settings->get('workforce.cash_advance.deduction_cap', on: Carbon::parse('2027-01-01')));
    }

    public function test_a_project_may_deviate_and_return_to_the_company_value(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        [$project, $other] = Project::factory()->count(2)->create()->all();
        $settings = $this->app->make(Settings::class);
        $own = ['from' => '08:00', 'until' => '17:00'];
        $key = 'workforce.hours.internal';

        $this->change($administrator, $key, $project, $own, '2027-01-04');
        $this->change($administrator, $key, $project, null, '2027-02-01');

        $this->assertSame($own, $settings->get($key, $project, Carbon::parse('2027-01-15')));
        $this->assertSame('07:00', $settings->get($key, $other, Carbon::parse('2027-01-15'))['from']);
        $this->assertSame('07:00', $settings->get($key, $project, Carbon::parse('2027-02-01'))['from']);
    }

    public function test_the_deduction_cap_cannot_differ_per_project(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->change($this->userWithRole(DefaultRole::SuperAdministrator), 'workforce.cash_advance.deduction_cap', Project::factory()->create(), '20', '2027-01-01');
    }

    public function test_only_users_with_permission_change_settings(): void
    {
        $project = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);

        $this->change($manager, 'workforce.overtime.latest_end', $project, '19:00', '2027-01-04');
        $this->assertDatabaseHas('settings', ['project_id' => $project->id]);

        $this->expectException(AuthorizationException::class);
        $this->change($manager, 'workforce.overtime.latest_end', null, '19:00', '2027-01-04');
    }

    public function test_saving_twice_for_one_date_keeps_one_entry(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);

        $this->change($administrator, 'workforce.cash_advance.payday', null, 4, '2027-01-04');
        $this->change($administrator, 'workforce.cash_advance.payday', null, 5, '2027-01-04');

        $this->assertSame([5], Setting::query()->get()->pluck('value')->all());
        $this->assertSame(2, AuditLog::query()->where('subject_type', 'setting')->count());
    }

    public function test_a_scheduled_value_can_be_cancelled_but_an_effective_one_cannot(): void
    {
        $this->travelTo('2026-12-23 08:00');
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $this->change($administrator, 'workforce.cash_advance.payday', null, 4, '2026-12-23');
        $this->change($administrator, 'workforce.cash_advance.payday', null, 5, '2026-12-30');
        [$effective, $scheduled] = Setting::query()->orderBy('effective_from')->get()->all();

        $this->app->make(ChangeSetting::class)->cancel($administrator, $scheduled);
        $this->assertSame(1, Setting::query()->count());

        $this->expectException(BusinessRuleViolation::class);
        $this->app->make(ChangeSetting::class)->cancel($administrator, $effective);
    }

    public function test_the_page_shows_values_in_indonesian(): void
    {
        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->get('/pengaturan')
            ->assertOk()->assertSee('07.00 sampai 17.00')->assertSee('30%')->assertSee('Rabu');
        $this->actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->get('/pengaturan')->assertForbidden();
    }

    public function test_a_project_manager_sets_hours_for_the_own_project_only(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);

        $this->actingAs($manager)->get("/proyek/{$other->code}/pengaturan")->assertNotFound();
        $this->actingAs($manager)->get("/proyek/{$project->code}/pengaturan")->assertOk()->assertSee('Mengikuti perusahaan')->assertDontSee('Batas potongan kasbon');

        Livewire::test(SettingsPage::class, ['project' => $project])
            ->call('edit', 'workforce.hours.internal')
            ->set(['value' => '8.30', 'until' => '17.30'])
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['from' => '08:30', 'until' => '17:30'], $this->app->make(Settings::class)->get('workforce.hours.internal', $project));
    }

    public function test_a_cap_above_half_of_the_wage_needs_a_second_confirmation(): void
    {
        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator));

        $page = Livewire::test(SettingsPage::class)->call('edit', 'workforce.cash_advance.deduction_cap')
            ->set('value', '60')->call('save')->assertHasErrors('confirmed')->assertSee('PP 36/2021');
        $this->assertSame(0, Setting::query()->count());

        $page->set('confirmed', true)->call('save')->assertHasNoErrors();
        $this->assertSame('60', $this->app->make(Settings::class)->get('workforce.cash_advance.deduction_cap'));
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_values_are_refused(string $key, array $input, string $field): void
    {
        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator));

        Livewire::test(SettingsPage::class)->call('edit', $key)->set($input)->call('save')->assertHasErrors($field);

        $this->assertSame(0, Setting::query()->count());
    }

    /**
     * @return array<string, array{string, array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'more than everything' => ['workforce.cash_advance.deduction_cap', ['value' => '101'], 'value'],
            'negative' => ['workforce.cash_advance.deduction_cap', ['value' => '-5'], 'value'],
            'words' => ['workforce.cash_advance.deduction_cap', ['value' => 'tiga puluh'], 'value'],
            'impossible hour' => ['workforce.overtime.latest_end', ['value' => '25.00'], 'value'],
            'end before start' => ['workforce.hours.internal', ['value' => '17.00', 'until' => '07.00'], 'until'],
            'unknown day' => ['workforce.cash_advance.payday', ['value' => '8'], 'value'],
            'number without sequence' => ['numbering.format', ['value' => '{JENIS}/{PROYEK}/{TAHUN}'], 'value'],
            'missing date' => ['workforce.cash_advance.payday', ['value' => '4', 'effective_from' => ''], 'effective_from'],
        ];
    }

    public function test_every_default_passes_its_own_validation(): void
    {
        foreach ($this->app->make(SettingCatalog::class)->all() as $setting) {
            [$value, $until] = $setting->type->toInput($setting->default);

            $this->assertTrue(validator(['value' => $value, 'until' => $until], $setting->type->rules($setting))->passes(), $setting->key);
            $this->assertEquals($setting->default, $setting->type->fromInput($value, $until), $setting->key);
        }
    }
}
