<?php

namespace Tests\Feature\Core\Audit;

use App\Core\Access\Actions\CreateUser;
use App\Core\Access\Actions\IssueTemporaryPassword;
use App\Core\Access\Actions\SaveRole;
use App\Core\Access\Actions\UpdateUser;
use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Audit\AuditEntry;
use App\Core\Audit\Livewire\AuditIndex;
use App\Core\Audit\Models\AuditLog;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Actions\CreateProject;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Core\Projects\ProjectStatus;
use App\Models\User;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    public function test_a_change_stores_who_did_it_and_both_values_in_words(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $project = Project::factory()->create(['ends_on' => '2027-04-30', 'status' => ProjectStatus::Planned]);
        $client = Client::factory()->create(['name' => 'PT Pengganti']);

        $this->actingAs($administrator);
        $project->update(['ends_on' => '2027-06-30', 'status' => ProjectStatus::Active, 'client_id' => $client->id]);

        $log = AuditLog::query()->latest('id')->firstOrFail();

        $this->assertSame(['updated', 'project', $project->id, $project->id, $administrator->id], [$log->action, $log->subject_type, $log->subject_id, $log->project_id, $log->user_id]);
        $this->assertSame('2027-04-30', $log->before['ends_on']);
        $this->assertSame('2027-06-30', $log->after['ends_on']);
        $this->assertSame(ProjectStatus::Active->label(), $log->after['status']);
        $this->assertSame('PT Pengganti', $log->after['client_id']);
        $this->assertArrayNotHasKey('name', $log->after);
    }

    public function test_saving_without_a_change_adds_no_entry(): void
    {
        $project = Project::factory()->create();
        $entries = AuditLog::query()->count();

        $project->update(['name' => $project->name]);

        $this->assertSame($entries, AuditLog::query()->count());
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        Client::factory()->create();
        $log = AuditLog::query()->firstOrFail();

        foreach ([fn () => $log->update(['note' => 'x']), fn () => $log->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The entry was changed.');
            } catch (LogicException) {
                $this->assertNull($log->fresh()->note);
            }
        }
    }

    public function test_passwords_never_reach_the_history(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $this->actingAs($administrator);

        $created = $this->app->make(CreateUser::class)->handle($administrator, ['name' => 'Siti', 'email' => 'siti@contoh.id', 'phone' => null], []);
        $password = $this->app->make(IssueTemporaryPassword::class)->handle($administrator, $created->user);

        $history = AuditLog::query()->get()->toJson();

        $this->assertStringContainsString('temporary_password_issued', $history);
        $this->assertStringNotContainsString($created->temporaryPassword, $history);
        $this->assertStringNotContainsString($password, $history);
        $this->assertStringNotContainsString($created->user->fresh()->password, $history);
        $this->assertStringNotContainsString('remember_token', $history);
    }

    public function test_role_and_permission_changes_are_recorded(): void
    {
        $owner = $this->userWithRole(DefaultRole::SuperAdministrator);
        $user = User::factory()->create();
        $this->actingAs($owner);

        $this->app->make(UpdateUser::class)->handle($owner, $user, ['name' => $user->name, 'email' => $user->email, 'phone' => null], [Role::fromDefault(DefaultRole::FinanceOfficer)->id]);
        $log = AuditLog::query()->where('action', 'roles_changed')->latest('id')->firstOrFail();
        $this->assertSame(['roles' => ['Petugas Keuangan']], $log->after);

        $this->app->make(SaveRole::class)->handle($owner, Role::fromDefault(DefaultRole::WarehouseOfficer), ['label' => 'Petugas Gudang', 'description' => 'Menerima barang dan mencatat stok.'], ['projects.view', 'audit.view']);
        $log = AuditLog::query()->where('action', 'permissions_changed')->latest('id')->firstOrFail();
        $this->assertSame(['Riwayat perubahan: Lihat'], $log->after['permissions_added']);
        $this->assertContains('Dokumen proyek: Lihat', $log->after['permissions_removed']);
    }

    public function test_assignments_and_module_switches_belong_to_the_project_history(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $this->actingAs($administrator);
        $project = $this->app->make(CreateProject::class)->handle($administrator, Project::factory()->make()->only(['code', 'name', 'client_id', 'contract_context', 'starts_on', 'ends_on', 'status']));
        $member = ProjectMember::factory()->for($project)->create();
        $member->delete();
        $this->app->make(ModuleActivation::class)->setForProject($project, 'logistics', false);
        $this->app->make(ModuleActivation::class)->setForProject($project, 'logistics', false);

        $this->assertSame(
            ['project.created', 'project_member.created', 'project_member.deleted', 'project.module_disabled'],
            AuditLog::query()->whereBelongsTo($project)->orderBy('id')->get()->map(fn (AuditLog $log): string => "{$log->subject_type}.{$log->action}")->all(),
        );
    }

    public function test_the_company_history_opens_only_with_permission(): void
    {
        $this->actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->get('/riwayat')->assertOk();
        $this->actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->get('/riwayat')->assertForbidden();
    }

    public function test_a_project_manager_sees_only_the_history_of_the_own_project(): void
    {
        $project = Project::factory()->create(['name' => 'Proyek Sendiri']);
        $other = Project::factory()->create(['name' => 'Proyek Orang Lain']);
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);

        $this->actingAs($manager)->get("/proyek/{$project->code}/riwayat")->assertOk()->assertSee('Proyek Sendiri')->assertDontSee('Proyek Orang Lain');
        $this->actingAs($manager)->get("/proyek/{$other->code}/riwayat")->assertNotFound();
        $this->actingAs($manager)->get('/riwayat')->assertForbidden();
        $this->actingAs($this->memberOf($project, DefaultRole::SiteSupervisor))->get("/proyek/{$project->code}/riwayat")->assertForbidden();
    }

    public function test_entries_with_a_required_permission_stay_hidden_from_others(): void
    {
        $project = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);
        AuditLog::query()->create(['project_id' => $project->id, 'action' => 'updated', 'subject_type' => 'pricing_rule', 'subject_label' => 'Margin yang terlihat', 'visible_with' => 'client-prices.view']);
        AuditLog::query()->create(['project_id' => $project->id, 'action' => 'opened', 'subject_type' => 'document', 'subject_label' => 'KTP Contoh', 'visible_with' => 'personal-data.view']);

        Livewire::actingAs($manager)->test(AuditIndex::class, ['project' => $project])
            ->assertSee('Margin yang terlihat')
            ->assertDontSee('KTP Contoh');
    }

    public function test_numbers_are_written_the_indonesian_way(): void
    {
        $log = new AuditLog(['before' => ['price' => '68000.00', 'value' => '8.0000'], 'after' => ['price' => '71500.50', 'value' => '8.5000']]);

        $changes = array_column((new AuditEntry($log))->changes(), null, 'field');

        $this->assertSame(['Rp68.000', 'Rp71.500,50'], [$changes['Harga']['before'], $changes['Harga']['after']]);
        $this->assertSame(['8', '8,5'], [$changes['Nilai']['before'], $changes['Nilai']['after']]);
    }

    public function test_the_history_can_be_filtered(): void
    {
        $this->travelTo('2026-12-01 09:00');
        Client::factory()->create(['name' => 'PT Awal Bulan']);
        $this->travelTo('2026-12-20 09:00');
        Client::factory()->create(['name' => 'PT Akhir Bulan']);

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(AuditIndex::class)
            ->set(['type' => 'client', 'from' => '2026-12-15', 'until' => '2026-12-20'])->call('filter')
            ->assertSee('PT Akhir Bulan')
            ->assertDontSee('PT Awal Bulan')
            ->set(['from' => 'bukan tanggal', 'until' => ''])->call('filter')
            ->assertSee('PT Awal Bulan');
    }

    public function test_an_entry_reads_as_a_sentence(): void
    {
        $entry = new AuditEntry(new AuditLog([
            'action' => 'updated', 'subject_type' => 'user', 'subject_label' => 'Siti',
            'before' => ['is_active' => true, 'phone' => null], 'after' => ['is_active' => false, 'phone' => '0812'],
        ]));

        $this->assertSame('Mengubah pengguna', $entry->sentence());
        $this->assertSame([
            ['field' => 'Aktif', 'before' => 'Ya', 'after' => 'Tidak'],
            ['field' => 'Telepon', 'before' => 'kosong', 'after' => '0812'],
        ], $entry->changes());
    }
}
