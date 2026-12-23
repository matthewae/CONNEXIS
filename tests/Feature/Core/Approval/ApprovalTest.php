<?php

namespace Tests\Feature\Core\Approval;

use App\Core\Access\Actions\DeleteRole;
use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Livewire\ApprovalFlows;
use App\Core\Approval\Livewire\ApprovalPanel;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Approval\Models\ApprovalStep;
use App\Core\Audit\Models\AuditLog;
use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Livewire\DocumentShow;
use App\Core\Documents\Models\Document;
use App\Core\Notifications\UserNotice;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    private Project $project;

    private User $supervisor;

    private User $manager;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        $this->project = Project::factory()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->document = Document::factory()->for($this->project)->create(['title' => 'Berita acara pengukuran', 'created_by' => $this->supervisor->id]);
    }

    private function submit(?User $user = null): ApprovalRequest
    {
        app(ChangeDocument::class)->submitForApproval($user ?? $this->supervisor, $this->document);

        return ApprovalRequest::query()->latest('id')->firstOrFail();
    }

    private function twoSteps(): void
    {
        Role::fromDefault(DefaultRole::FinanceOfficer)->givePermissionTo('documents.approve');

        foreach ([DefaultRole::ProjectManager, DefaultRole::FinanceOfficer] as $index => $role) {
            ApprovalStep::query()->create(['document_type' => 'project-document', 'position' => $index + 1, 'role_id' => Role::fromDefault($role)->id]);
        }
    }

    public function test_a_document_is_submitted_and_approved_by_the_project_manager(): void
    {
        Livewire::actingAs($this->supervisor)->test(DocumentShow::class, ['project' => $this->project, 'document' => $this->document])
            ->call('submitForApproval')->assertRedirect();

        $request = ApprovalRequest::query()->sole();
        $this->assertSame(DocumentStatus::Pending, $this->document->fresh()?->status);
        Notification::assertSentTo($this->manager, UserNotice::class, fn (UserNotice $notice): bool => $notice->title === 'Berita acara pengukuran, versi 1 menunggu persetujuan Anda');

        $this->actingAs($this->manager)->get('/persetujuan')->assertOk()->assertSee('Berita acara pengukuran, versi 1')->assertSee('1 dokumen');
        $this->get('/')->assertOk()->assertSee('Menunggu persetujuan Anda');

        Livewire::actingAs($this->manager)->test(ApprovalPanel::class, ['subject' => $this->document])
            ->assertSee('Setujui')->call('approve', $request->id, 1)->assertRedirect("/proyek/{$this->project->code}/dokumen/{$this->document->id}");

        $this->assertSame(DocumentStatus::Approved, $this->document->fresh()->status);
        $this->assertSame(ApprovalStatus::Approved, $request->fresh()?->status);
        Notification::assertSentTo($this->supervisor, UserNotice::class, fn (UserNotice $notice): bool => $notice->title === 'Berita acara pengukuran, versi 1 disetujui');
        $this->assertSame(['submitted', 'approved'], AuditLog::query()->where('subject_type', 'document')->whereIn('action', ['submitted', 'approved'])->orderBy('id')->pluck('action')->all());
        $this->actingAs($this->manager)->get('/persetujuan')->assertSee('Tidak ada yang menunggu');
    }

    public function test_nobody_approves_their_own_submission(): void
    {
        $owner = $this->userWithRole(DefaultRole::SuperAdministrator);

        foreach ([$this->manager, $owner] as $submitter) {
            $this->document->update(['status' => DocumentStatus::Draft]);
            $request = $this->submit($submitter);

            $this->assertFalse(app(ApprovalAuthority::class)->canDecide($submitter, $request));
            $this->assertEmpty(app(ApprovalAuthority::class)->waitingFor($submitter));

            try {
                app(DecideApproval::class)->approve($submitter, $request->id, 1);
                $this->fail('The submitter approved their own document.');
            } catch (AuthorizationException) {
                $this->assertSame(ApprovalStatus::Pending, $request->fresh()?->status);
            }

            app(WithdrawApproval::class)->handle($submitter, $request->id);
        }
    }

    public function test_only_the_role_of_the_step_or_a_super_administrator_decides(): void
    {
        $request = $this->submit();
        $authority = app(ApprovalAuthority::class);

        $this->assertTrue($authority->canDecide($this->manager, $request));
        $this->assertTrue($authority->canDecide($this->userWithRole(DefaultRole::SuperAdministrator), $request));
        $this->assertTrue($authority->canDecide($this->userWithRole(DefaultRole::ProjectManager), $request), 'A company role covers every project.');

        $this->assertFalse($authority->canDecide($this->userWithRole(DefaultRole::CompanyAdministrator), $request));
        $this->assertFalse($authority->canDecide($this->memberOf($this->project, DefaultRole::SiteSupervisor), $request));
        $this->assertFalse($authority->canDecide($this->memberOf(Project::factory()->create(), DefaultRole::ProjectManager), $request), 'A manager of another project may not decide.');

        $this->manager->forceFill(['is_active' => false])->save();
        $this->assertFalse($authority->canDecide($this->manager->fresh() ?? $this->manager, $request));
    }

    public function test_a_rejection_needs_a_reason_and_lets_the_author_correct_the_document(): void
    {
        $request = $this->submit();

        $panel = Livewire::actingAs($this->manager)->test(ApprovalPanel::class, ['subject' => $this->document]);
        $panel->call('reject', $request->id, 1)->assertHasErrors('reason');
        $panel->set('reason', 'Tanda tangan pengawas belum ada')->call('reject', $request->id, 1)->assertHasNoErrors()->assertRedirect();

        $this->assertSame(DocumentStatus::Rejected, $this->document->fresh()?->status);
        Notification::assertSentTo($this->supervisor, UserNotice::class, fn (UserNotice $notice): bool => str_contains($notice->message, 'Tanda tangan pengawas belum ada'));

        $this->submit();
        $this->assertSame(DocumentStatus::Pending, $this->document->fresh()->status);
        $this->actingAs($this->supervisor)->get("/proyek/{$this->project->code}/dokumen/{$this->document->id}")->assertSee('Pengajuan sebelumnya (1)')->assertSee('Tanda tangan pengawas belum ada');
    }

    public function test_two_steps_are_taken_in_order_and_a_double_click_takes_only_one(): void
    {
        $this->twoSteps();
        $finance = $this->userWithRole(DefaultRole::FinanceOfficer);
        $request = $this->submit();
        $decide = app(DecideApproval::class);

        $this->assertFalse(app(ApprovalAuthority::class)->canDecide($finance, $request));
        $decide->approve($this->manager, $request->id, 1);

        $this->assertSame(DocumentStatus::Pending, $this->document->fresh()?->status);
        $this->assertSame(2, $request->fresh()?->current_step);
        Notification::assertSentTo($finance, UserNotice::class);
        $this->assertCount(1, app(ApprovalAuthority::class)->waitingFor($finance));

        try {
            $decide->approve($this->userWithRole(DefaultRole::SuperAdministrator), $request->id, 1);
            $this->fail('A stale page approved the next step.');
        } catch (BusinessRuleViolation) {
            $this->assertSame(2, $request->fresh()->current_step);
        }

        $decide->approve($finance, $request->id, 2);
        $this->assertSame(DocumentStatus::Approved, $this->document->fresh()->status);

        $this->expectException(BusinessRuleViolation::class);
        $decide->reject($finance, $request->id, 2, 'Terlambat');
    }

    public function test_the_submitter_can_withdraw_until_there_is_a_decision(): void
    {
        $request = $this->submit();

        try {
            app(WithdrawApproval::class)->handle($this->manager, $request->id);
            $this->fail('Someone else withdrew the request.');
        } catch (AuthorizationException) {
            $this->assertSame(ApprovalStatus::Pending, $request->fresh()?->status);
        }

        Livewire::actingAs($this->supervisor)->test(ApprovalPanel::class, ['subject' => $this->document])->assertSee('Tarik pengajuan')->call('withdraw', $request->id)->assertRedirect();
        $this->assertSame(DocumentStatus::Draft, $this->document->fresh()?->status);

        $this->expectException(BusinessRuleViolation::class);
        app(DecideApproval::class)->approve($this->manager, $request->id, 1);
    }

    public function test_a_submission_without_anyone_who_can_approve_is_refused(): void
    {
        try {
            $this->submit($this->manager);
            $this->fail('Nobody can approve this document.');
        } catch (BusinessRuleViolation) {
            $this->assertSame(DocumentStatus::Draft, $this->document->fresh()?->status);
            $this->assertDatabaseEmpty(ApprovalRequest::class);
        }

        $owner = $this->userWithRole(DefaultRole::SuperAdministrator);
        $this->submit($this->manager);
        Notification::assertSentTo($owner, UserNotice::class);
    }

    public function test_an_approver_must_be_allowed_to_open_the_document(): void
    {
        $this->document->update(['confidentiality' => DocumentConfidentiality::PersonalData]);
        $owner = $this->userWithRole(DefaultRole::SuperAdministrator);

        $request = $this->submit();

        Notification::assertNotSentTo($this->manager, UserNotice::class);
        Notification::assertSentTo($owner, UserNotice::class);
        $this->assertFalse(app(ApprovalAuthority::class)->canDecide($this->manager, $request));
        Livewire::actingAs($this->manager)->test(ApprovalPanel::class, ['subject' => $this->document])->assertNotFound();
    }

    public function test_the_company_chooses_the_approvers_and_running_requests_keep_theirs(): void
    {
        $running = $this->submit();
        Role::fromDefault(DefaultRole::FinanceOfficer)->givePermissionTo('documents.approve');
        $manager = (string) Role::fromDefault(DefaultRole::ProjectManager)->id;
        $finance = (string) Role::fromDefault(DefaultRole::FinanceOfficer)->id;

        $page = Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ApprovalFlows::class)
            ->assertSet('steps.project-document', [$manager])
            ->assertDontSee('Petugas Gudang')
            ->call('addStep', 'project-document')->call('save', 'project-document')->assertHasErrors('steps.project-document.1');
        $page->set('steps.project-document.1', $manager)->call('save', 'project-document');
        $this->assertDatabaseEmpty(ApprovalStep::class);
        $page->set('steps.project-document.1', $finance)->call('save', 'project-document')->assertHasNoErrors();

        $this->assertSame([(int) $manager, (int) $finance], ApprovalStep::query()->orderBy('position')->pluck('role_id')->all());
        $this->assertCount(1, $running->fresh()->steps ?? []);
        $this->assertDatabaseHas(AuditLog::class, ['subject_type' => 'approval_flow', 'action' => 'updated']);

        $page->set('steps.project-document.1', (string) Role::fromDefault(DefaultRole::WarehouseOfficer)->id)->call('save', 'project-document');
        $this->assertSame([(int) $manager, (int) $finance], ApprovalStep::query()->orderBy('position')->pluck('role_id')->all(), 'A role without the approve permission is refused.');
    }

    #[TestWith([DefaultRole::ProjectManager])]
    #[TestWith([DefaultRole::FinanceOfficer])]
    public function test_only_people_who_manage_settings_choose_approvers(DefaultRole $role): void
    {
        $this->actingAs($this->userWithRole($role))->get('/pengaturan/persetujuan')->assertForbidden();
        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->get('/pengaturan/persetujuan')->assertOk();
    }

    public function test_a_role_that_approves_documents_cannot_be_deleted(): void
    {
        $role = Role::query()->create(['name' => 'direktur', 'guard_name' => 'web', 'label' => 'Direktur']);
        ApprovalStep::query()->create(['document_type' => 'project-document', 'position' => 1, 'role_id' => $role->id]);

        $this->expectException(BusinessRuleViolation::class);
        app(DeleteRole::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), $role);
    }
}
