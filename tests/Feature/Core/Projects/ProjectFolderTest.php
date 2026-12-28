<?php

namespace Tests\Feature\Core\Projects;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\Actions\SaveProjectFolder;
use App\Core\Projects\Livewire\ProjectForm;
use App\Core\Projects\Livewire\ProjectIndex;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Projects\ProjectGroup;
use App\Core\Projects\ProjectStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A school whose primary and secondary buildings are separate projects in one folder.
 */
class ProjectFolderTest extends TestCase
{
    private User $administrator;

    private ProjectFolder $school;

    private Project $primary;

    private Project $secondary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $this->school = ProjectFolder::factory()->create(['name' => 'Revitalisasi Sekolah Alam']);
        $this->primary = Project::factory()->for($this->school, 'folder')->create(['name' => 'Gedung SD', 'starts_on' => '2027-01-04', 'ends_on' => '2027-06-30']);
        $this->secondary = Project::factory()->for($this->school, 'folder')->create(['name' => 'Gedung SMP', 'starts_on' => '2027-03-01', 'ends_on' => '2027-09-30', 'status' => ProjectStatus::Planned]);
    }

    /**
     * @return list<array{?string, list<string>}> folder and projects per line of the list
     */
    private function lines(User $user, string $search = ''): array
    {
        return Livewire::actingAs($user)->test(ProjectIndex::class)->set('search', $search)->viewData('groups')->getCollection()
            ->map(fn (ProjectGroup $group): array => [$group->folder?->name, $group->projects->pluck('name')->all()])->all();
    }

    public function test_projects_of_one_folder_stay_together_and_others_stand_alone(): void
    {
        Project::factory()->create(['name' => 'Ruko Melati', 'starts_on' => '2027-02-01']);
        $small = ProjectFolder::factory()->create(['name' => 'Rumah Sakit Bunda']);
        Project::factory()->for($small, 'folder')->create(['name' => 'Gedung rawat inap', 'starts_on' => '2026-01-05']);

        // The newest project decides where its folder is, and a folder with one project looks the same.
        $this->assertSame([
            ['Revitalisasi Sekolah Alam', ['Gedung SD', 'Gedung SMP']],
            [null, ['Ruko Melati']],
            ['Rumah Sakit Bunda', ['Gedung rawat inap']],
        ], $this->lines($this->administrator));

        $this->actingAs($this->administrator)->get(route('projects.index'))->assertOk()
            ->assertSeeInOrder(['Revitalisasi Sekolah Alam', '2 proyek', '4 Jan 2027 sampai 30 Sep 2027', '1 berjalan, 1 persiapan', 'Gedung SD', 'Gedung SMP', 'Ruko Melati']);
    }

    public function test_searching_for_a_folder_finds_its_projects(): void
    {
        Project::factory()->create(['name' => 'Ruko Melati']);

        $this->assertSame([['Revitalisasi Sekolah Alam', ['Gedung SD', 'Gedung SMP']]], $this->lines($this->administrator, 'sekolah alam'));
        $this->assertSame([['Revitalisasi Sekolah Alam', ['Gedung SMP']]], $this->lines($this->administrator, 'gedung smp'));
    }

    public function test_a_page_never_cuts_a_folder_in_two(): void
    {
        Project::factory()->count(20)->create(['starts_on' => '2027-02-01']);

        $first = Livewire::actingAs($this->administrator)->test(ProjectIndex::class);
        $groups = $first->viewData('groups');

        $this->assertSame([21, 20, 21], [$groups->total(), $groups->count(), $groups->getCollection()->sum(fn (ProjectGroup $group): int => $group->projects->count())]);
        $this->assertCount(1, $first->call('gotoPage', 2)->viewData('groups'));
    }

    public function test_employees_see_only_their_own_projects_in_a_folder(): void
    {
        $manager = $this->memberOf($this->primary, DefaultRole::ProjectManager);
        ProjectFolder::factory()->create(['name' => 'Folder rahasia']);

        $this->assertSame([['Revitalisasi Sekolah Alam', ['Gedung SD']]], $this->lines($manager));
        $this->actingAs($manager)->get(route('projects.index'))->assertOk()->assertSee('1 proyek')->assertDontSee('Gedung SMP')->assertDontSee('Folder rahasia')->assertDontSee('Atur folder');
        $this->actingAs($manager)->get(route('projects.show', $this->primary))->assertOk()->assertSee('Revitalisasi Sekolah Alam')->assertDontSee('Gedung SMP');
    }

    public function test_an_administrator_makes_a_folder_from_existing_projects(): void
    {
        $offices = Project::factory()->count(2)->create();

        $page = Livewire::actingAs($this->administrator)->test(ProjectIndex::class)->call('editFolder')
            ->set('folderName', 'revitalisasi sekolah alam')->set('folderProjects', [(string) $offices[0]->id]);

        $page->set('folderName', '  Kantor cabang ')->call('saveFolder')->assertHasNoErrors()->assertDispatched('toast');

        $folder = ProjectFolder::query()->where('name', 'Kantor cabang')->sole();
        $this->assertSame([$offices[0]->id], $folder->projects()->pluck('id')->all());
        $this->assertSame(['project_folder_id' => 'Kantor cabang'], AuditLog::query()->where('subject_type', 'project')->where('subject_id', $offices[0]->id)->where('action', 'updated')->sole()->after);

        $page->call('editFolder', $folder->id)->assertSet('folderProjects', [(string) $offices[0]->id])
            ->set('folderProjects', [(string) $offices[1]->id])->call('saveFolder');
        $this->assertSame([$offices[1]->id], $folder->projects()->pluck('id')->all());
    }

    public function test_a_folder_name_is_used_once(): void
    {
        Livewire::actingAs($this->administrator)->test(ProjectIndex::class)->call('editFolder')
            ->set('folderName', 'Revitalisasi Sekolah Alam')->call('saveFolder')->assertHasErrors(['folderName' => 'unique']);

        Livewire::actingAs($this->administrator)->test(ProjectIndex::class)->call('editFolder', $this->school->id)->call('saveFolder')->assertHasNoErrors();
    }

    public function test_deleting_a_folder_keeps_its_projects(): void
    {
        Livewire::actingAs($this->administrator)->test(ProjectIndex::class)->call('deleteFolder', $this->school->id);

        $this->assertModelMissing($this->school);
        $this->assertSame([null, null], [$this->primary->refresh()->project_folder_id, $this->secondary->refresh()->project_folder_id]);
    }

    public function test_a_project_manager_cannot_change_folders(): void
    {
        $manager = $this->memberOf($this->primary, DefaultRole::ProjectManager);

        Livewire::actingAs($manager)->test(ProjectIndex::class)->call('editFolder', $this->school->id)->assertForbidden();
        Livewire::actingAs($manager)->test(ProjectIndex::class)->call('saveFolder')->assertForbidden();
        Livewire::actingAs($manager)->test(ProjectIndex::class)->call('deleteFolder', $this->school->id)->assertForbidden();
        $this->assertThrows(fn () => app(SaveProjectFolder::class)->handle($manager, null, 'Baru'), AuthorizationException::class);
        $this->assertModelExists($this->school);

        // Changing his own project neither shows folders nor moves the project.
        Livewire::actingAs($manager)->test(ProjectForm::class, ['project' => $this->primary])
            ->assertDontSee('Tanpa folder')->set('folder', '')->set('name', 'Gedung SD baru')->call('save')->assertHasNoErrors();
        $this->assertSame(['Gedung SD baru', $this->school->id], [$this->primary->refresh()->name, $this->primary->project_folder_id]);
    }

    public function test_a_new_project_goes_into_an_existing_or_a_new_folder(): void
    {
        $fill = fn (string $code) => Livewire::withQueryParams(['folder' => $this->school->id])->actingAs($this->administrator)->test(ProjectForm::class)
            ->assertSet('folder', (string) $this->school->id)
            ->fill(['code' => $code, 'name' => "Gedung {$code}", 'client_id' => (string) Client::factory()->create()->id, 'contract_context' => 'private', 'starts_on' => '2027-01-04']);

        $fill('ALAM-SMA')->call('save')->assertHasNoErrors();
        $this->assertSame(3, $this->school->projects()->count());

        $fill('KLINIK')->set('folder', ProjectForm::NEW_FOLDER)->call('save')->assertHasErrors('folder_name')
            ->set('folder_name', 'Klinik Harapan')->call('save')->assertHasNoErrors();
        $this->assertSame('Klinik Harapan', Project::query()->where('code', 'KLINIK')->sole()->folder?->name);

        $fill('TUNGGAL')->set('folder', '')->call('save')->assertHasNoErrors();
        $this->assertNull(Project::query()->where('code', 'TUNGGAL')->sole()->project_folder_id);
    }

    public function test_the_project_switcher_shows_folders(): void
    {
        Project::factory()->create(['name' => 'Aula kota']);

        $this->actingAs($this->administrator)->get(route('home'))->assertOk()
            ->assertSeeInOrder(['Pilih proyek', 'Aula kota', 'Revitalisasi Sekolah Alam', 'Gedung SD', 'Gedung SMP', 'Lihat semua proyek']);
    }
}
