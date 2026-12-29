<?php

namespace Tests\Feature\Integration;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\Livewire\ApprovalIndex;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Costing\ProjectCostReport;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Models\User;
use App\Modules\Logistics\Actions\ChangeOrder;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\TransportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Someone switches off transport while there is still work in it.
 */
class InactiveModuleTest extends TestCase
{
    private Project $project;

    private User $officer;

    private User $manager;

    private ModuleActivation $modules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        $this->project = Project::factory()->withModules()->create();
        $this->officer = $this->memberOf($this->project, DefaultRole::LogisticsOfficer);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->memberOf($this->project, DefaultRole::FinanceOfficer);
        $this->modules = app(ModuleActivation::class);
    }

    private function submittedOrder(): TransportOrder
    {
        $order = TransportOrder::factory()->for($this->project)->status(TransportStatus::Draft)->withLine()
            ->create(['created_by' => $this->officer->id, 'transported_on' => '2026-06-18']);
        app(ChangeOrder::class)->submit($this->officer, $order);

        return $order->refresh();
    }

    public function test_a_pending_approval_waits_unseen_until_the_module_returns(): void
    {
        $order = $this->submittedOrder();
        $waiting = fn (): array => app(ApprovalAuthority::class)->waitingFor($this->manager)->map->subject_label->all();
        $this->assertCount(1, $waiting());

        $this->modules->setForProject($this->project, 'logistics', false);

        $this->assertSame([], $waiting());
        $this->actingAs($this->manager)->get('/')->assertOk()->assertDontSee($order->number);
        Livewire::actingAs($this->officer)->test(ApprovalIndex::class)
            ->assertSee([$order->number, 'Modulnya sedang dimatikan'])->assertDontSeeHtml($order->approvalUrl());

        $this->modules->setForProject($this->project, 'logistics', true);

        $this->assertCount(1, $waiting());
        $this->actingAs($this->manager)->get('/')->assertSee($order->number);
    }

    public function test_nobody_decides_about_a_module_that_is_switched_off(): void
    {
        $this->submittedOrder();
        $this->modules->setForCompany('logistics', false);

        $this->expectException(AuthorizationException::class);

        app(DecideApproval::class)->approve($this->manager, ApprovalRequest::query()->sole()->id, 1);
    }

    public function test_the_client_never_receives_a_recap_that_lacks_the_work_of_a_module_that_was_switched_off(): void
    {
        $order = TransportOrder::factory()->for($this->project)->status(TransportStatus::Approved)->withLine()->create(['transported_on' => '2026-06-15']);
        $this->modules->setForProject($this->project, 'logistics', false);
        $filter = new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-20'));

        $gap = app(ProjectCostReport::class)->gap($this->project, $filter);

        $this->assertStringContainsString("Volume angkutan {$order->number} belum dicatat", (string) $gap);
        $this->assertStringContainsString('Modul Logistik sedang dimatikan', (string) $gap);
        $this->actingAs($this->manager)->get(route('projects.reports.index', [$this->project, 'laporan' => 'rekap-biaya', ...$filter->toQuery()]))
            ->assertOk()->assertSee('Modul Logistik sedang dimatikan');
        $this->get(route('projects.reports.pdf', [$this->project, 'rekap-biaya', 'eksternal', ...$filter->toQuery()]))->assertRedirect();
    }

    public function test_an_old_link_explains_that_the_module_is_switched_off(): void
    {
        $order = $this->submittedOrder();
        $this->modules->setForProject($this->project, 'logistics', false);

        $this->actingAs($this->manager)->get($order->approvalUrl())->assertNotFound()
            ->assertSee(['Modul Logistik sedang dimatikan', 'Datanya tetap tersimpan', route('projects.show', $this->project)]);
        $this->get(route('logistics.types.index'))->assertOk();

        $this->modules->setForCompany('logistics', false);

        $this->get(route('logistics.types.index'))->assertNotFound()->assertSee('Modul Logistik sedang dimatikan');
        $this->actingAs($this->memberOf(Project::factory()->create(), DefaultRole::ProjectManager))
            ->get($order->approvalUrl())->assertNotFound()->assertDontSee('Logistik');
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Alamatnya salah');
    }
}
