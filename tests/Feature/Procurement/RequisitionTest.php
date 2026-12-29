<?php

namespace Tests\Feature\Procurement;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\Actions\SaveItem;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Unit;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Procurement\Actions\ChangeRequisition;
use App\Modules\Procurement\Livewire\RequisitionForm;
use App\Modules\Procurement\Livewire\RequisitionIndex;
use App\Modules\Procurement\Livewire\RequisitionShow;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class RequisitionTest extends TestCase
{
    private Project $project;

    private User $supervisor;

    private User $manager;

    private Item $rebar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->rebar = Item::factory()->create(['name' => 'Besi beton D13']);
        $this->rebar->conversions()->create(['unit_id' => Unit::factory()->create(['symbol' => 'btg'])->id, 'factor' => '12.48']);
    }

    private function fillForm(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->supervisor)->test(RequisitionForm::class, ['project' => $this->project])
            ->set('purpose', 'Pengecoran kolom')
            ->set('needed_on', today()->addDays(5)->toDateString())
            ->set('lines', [['key' => 'a', 'item_id' => (string) $this->rebar->id, 'unit_id' => (string) $this->rebar->conversions()->value('unit_id'), 'quantity' => '1.250,5', 'notes' => 'Panjang 12 m']]);
    }

    private function submitted(string $quantity = '100'): Requisition
    {
        $requisition = Requisition::factory()->for($this->project)->withItem($this->rebar, $quantity)->create();
        app(ChangeRequisition::class)->submit($this->supervisor, $requisition);

        return $requisition->refresh();
    }

    private function approve(Requisition $requisition): Requisition
    {
        app(DecideApproval::class)->approve($this->manager, ApprovalRequest::query()->whereMorphedTo('approvable', $requisition)->latest('id')->firstOrFail()->id, 1);

        return $requisition->refresh();
    }

    public function test_a_supervisor_writes_a_request_and_submits_it_in_one_step(): void
    {
        $this->fillForm()->call('save', true)->assertHasNoErrors()->assertRedirect();

        $requisition = Requisition::query()->with('items')->firstOrFail();
        $line = $requisition->items->sole();
        $this->assertSame(RequisitionStatus::Pending, $requisition->status);
        $this->assertStringContainsString('/PB/', $requisition->number);
        $this->assertSame(['1250.5000', '1250.5000', '12.4800'], [$line->quantity, $line->approved_quantity, $line->unit_factor]);
        $this->assertSame(1, ApprovalRequest::query()->whereMorphedTo('approvable', $requisition)->count());
    }

    public function test_nothing_is_stored_when_nobody_can_approve(): void
    {
        $this->manager->projectMemberships()->delete();

        $this->fillForm()->call('save', true)->assertDispatched('toast')->assertNoRedirect();

        $this->assertSame(0, Requisition::query()->count());
    }

    public function test_a_request_needs_a_purpose_a_date_and_at_least_one_item(): void
    {
        Livewire::actingAs($this->supervisor)->test(RequisitionForm::class, ['project' => $this->project])
            ->set('needed_on', today()->subDay()->toDateString())
            ->call('save')
            ->assertHasErrors(['purpose', 'needed_on', 'lines']);

        $this->fillForm()->set('lines.0.quantity', '0')->call('save')->assertHasErrors('lines.0.quantity');
    }

    public function test_a_unit_that_does_not_belong_to_the_item_is_refused(): void
    {
        $this->fillForm()->set('lines.0.unit_id', (string) Unit::factory()->create()->id)->call('save')
            ->assertDispatched('toast')
            ->assertNoRedirect();

        $this->assertSame(0, Requisition::query()->count());
    }

    public function test_people_who_only_read_requests_cannot_write_them(): void
    {
        $finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);

        $this->actingAs($finance)->get(route('procurement.requisitions.index', $this->project))->assertOk()->assertDontSee('Buat permintaan');
        $this->actingAs($finance)->get(route('procurement.requisitions.create', $this->project))->assertForbidden();
    }

    public function test_a_finished_project_takes_no_new_requests(): void
    {
        $this->project->update(['status' => ProjectStatus::Completed]);

        $this->fillForm()->call('save')->assertDispatched('toast')->assertNoRedirect();
        $this->assertSame(0, Requisition::query()->count());
    }

    public function test_a_request_of_another_project_is_not_found(): void
    {
        $other = Requisition::factory()->withItem()->create();

        $this->actingAs($this->supervisor)->get(route('procurement.requisitions.show', [$this->project, $other]))->assertNotFound();
        $this->actingAs($this->supervisor)->get(route('procurement.requisitions.edit', [$this->project, $other]))->assertNotFound();
    }

    public function test_a_submitted_request_cannot_be_edited(): void
    {
        $requisition = $this->submitted();

        $this->actingAs($this->supervisor)->get(route('procurement.requisitions.edit', [$this->project, $requisition]))->assertNotFound();
    }

    public function test_a_correction_is_recorded_line_by_line(): void
    {
        $requisition = Requisition::factory()->for($this->project)->withItem($this->rebar, '100')->create();

        Livewire::actingAs($this->supervisor)->test(RequisitionForm::class, ['project' => $this->project, 'requisition' => $requisition])
            ->set('lines.0.quantity', '80')
            ->call('save')->assertHasNoErrors();

        $change = AuditLog::query()->where('subject_type', 'requisition')->where('subject_id', $requisition->id)->where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertStringContainsString('100', $change->before['lines'][0]);
        $this->assertStringContainsString('80', $change->after['lines'][0]);
    }

    public function test_the_approver_lowers_quantities_before_approving(): void
    {
        $requisition = $this->submitted('100');
        $line = $requisition->items->sole();

        Livewire::actingAs($this->manager)->test(RequisitionShow::class, ['project' => $this->project, 'requisition' => $requisition])
            ->assertSee('Sesuaikan jumlah')
            ->set("approved.{$line->id}", '60')
            ->call('adjust')->assertHasNoErrors()->assertRedirect();

        $this->approve($requisition);
        $this->assertSame(['100.0000', '60.0000'], [$line->refresh()->quantity, $line->approved_quantity]);
        $this->assertSame(RequisitionStatus::Approved, $requisition->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'quantities_adjusted')->count());
    }

    public function test_an_approver_cannot_approve_more_than_was_asked_or_nothing_at_all(): void
    {
        $requisition = $this->submitted('100');
        $line = $requisition->items->sole();

        foreach (['101', '0'] as $quantity) {
            try {
                app(ChangeRequisition::class)->adjustQuantities($this->manager, $requisition, [$line->id => $quantity]);
                $this->fail("{$quantity} should have been refused.");
            } catch (BusinessRuleViolation) {
                $this->assertSame('100.0000', $line->refresh()->approved_quantity);
            }
        }
    }

    public function test_the_requester_cannot_adjust_quantities(): void
    {
        $requisition = $this->submitted();

        Livewire::actingAs($this->supervisor)->test(RequisitionShow::class, ['project' => $this->project, 'requisition' => $requisition])->assertDontSee('Sesuaikan jumlah');

        $this->expectException(AuthorizationException::class);
        app(ChangeRequisition::class)->adjustQuantities($this->supervisor, $requisition, [$requisition->items->sole()->id => '1']);
    }

    public function test_an_item_approved_for_zero_is_closed(): void
    {
        $requisition = Requisition::factory()->for($this->project)->withItem($this->rebar)->withItem()->create();
        app(ChangeRequisition::class)->submit($this->supervisor, $requisition);
        [$first, $second] = $requisition->items()->get();
        app(ChangeRequisition::class)->adjustQuantities($this->manager, $requisition, [$first->id => '0']);

        $this->approve($requisition);

        $this->assertSame([RequisitionItemStatus::Closed, RequisitionItemStatus::Open], [$first->refresh()->status, $second->refresh()->status]);
    }

    public function test_a_rejected_request_can_be_corrected_and_submitted_again(): void
    {
        $requisition = $this->submitted();
        app(DecideApproval::class)->reject($this->manager, ApprovalRequest::query()->firstOrFail()->id, 1, 'Kurangi jumlahnya.');

        $this->assertSame(RequisitionStatus::Rejected, $requisition->refresh()->status);
        app(ChangeRequisition::class)->submit($this->supervisor, $requisition);
        $this->assertSame(RequisitionStatus::Pending, $requisition->refresh()->status);
    }

    public function test_the_rest_of_an_item_can_be_closed_when_nothing_is_on_its_way(): void
    {
        $requisition = $this->approve($this->submitted());
        $line = $requisition->items->sole();
        $order = PurchaseOrder::factory()->for($this->project)->status(PurchaseOrderStatus::Approved)->withLine($line, '40')->create();

        try {
            app(ChangeRequisition::class)->closeLine($this->supervisor, $requisition, $line->id, 'Cukup');
            $this->fail('An item that is on its way should not be closed.');
        } catch (BusinessRuleViolation) {
            $this->assertSame(RequisitionItemStatus::Open, $line->refresh()->status);
        }

        $order->update(['status' => PurchaseOrderStatus::Cancelled]);
        app(ChangeRequisition::class)->closeLine($this->supervisor, $requisition, $line->id, 'Cukup');

        $this->assertSame([RequisitionItemStatus::Closed, RequisitionStatus::Completed], [$line->refresh()->status, $requisition->refresh()->status]);
    }

    public function test_a_request_that_is_being_bought_cannot_be_cancelled(): void
    {
        $requisition = $this->approve($this->submitted());
        $requisition->update(['status' => RequisitionStatus::Purchasing]);

        $this->expectException(BusinessRuleViolation::class);
        app(ChangeRequisition::class)->cancel($this->supervisor, $requisition, 'Batal');
    }

    public function test_cancelling_keeps_the_request_with_its_reason(): void
    {
        $requisition = $this->approve($this->submitted());

        Livewire::actingAs($this->supervisor)->test(RequisitionShow::class, ['project' => $this->project, 'requisition' => $requisition])
            ->set('cancel_reason', 'Pekerjaan ditunda')
            ->call('cancel')->assertHasNoErrors();

        $this->assertSame(RequisitionStatus::Cancelled, $requisition->refresh()->status);
        $this->assertSame('Pekerjaan ditunda', AuditLog::query()->where('subject_type', 'requisition')->where('subject_id', $requisition->id)->where('action', 'voided')->value('note'));
    }

    public function test_the_list_finds_requests_by_item_and_shows_only_this_project(): void
    {
        Requisition::factory()->for($this->project)->withItem($this->rebar)->create(['purpose' => 'Kolom lantai dua']);
        Requisition::factory()->for($this->project)->withItem()->create(['purpose' => 'Pasangan bata']);
        Requisition::factory()->withItem($this->rebar)->create(['purpose' => 'Proyek lain']);

        Livewire::actingAs($this->supervisor)->test(RequisitionIndex::class, ['project' => $this->project])
            ->set('search', 'besi beton')->call('filter')
            ->assertSee('Kolom lantai dua')
            ->assertDontSee('Pasangan bata')
            ->assertDontSee('Proyek lain');
    }

    public function test_the_base_unit_of_a_requested_item_is_fixed(): void
    {
        $this->submitted();

        $this->expectException(BusinessRuleViolation::class);
        app(SaveItem::class)->handle($this->rebar, [
            'code' => $this->rebar->code, 'name' => $this->rebar->name, 'item_category_id' => $this->rebar->item_category_id,
            'unit_id' => Unit::factory()->create()->id, 'tracking' => ItemTracking::Quantity->value, 'specification' => null, 'is_active' => true,
        ], []);
    }

    public function test_an_older_installation_lets_project_managers_write_requests_after_updating(): void
    {
        $role = Role::fromDefault(DefaultRole::ProjectManager);
        $role->revokePermissionTo('procurement.requests.manage');

        (require app_path('Modules/Procurement/Database/Migrations/2026_12_23_160002_let_project_managers_write_requisitions.php'))->up();

        $this->assertTrue($role->permissions()->where('name', 'procurement.requests.manage')->exists());
    }
}
