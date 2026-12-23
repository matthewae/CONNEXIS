<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Documents\Models\PersonalFile;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\Actions\WorkerFiles;
use App\Modules\Workforce\Actions\WorkerIdentities;
use App\Modules\Workforce\CheckIdentities;
use App\Modules\Workforce\Livewire\WorkerShow;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Models\WorkerIdentity;
use App\Modules\Workforce\WorkerFileKind;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PersonalDataTest extends TestCase
{
    private const NUMBER = '9999010101900001';

    private Project $project;

    private Worker $worker;

    private User $administrator;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->project = Project::factory()->withModules()->create();
        $this->worker = Worker::factory()->onCrewOf($this->project)->create(['name' => 'Budi']);
        $this->administrator = $this->userWithRole(DefaultRole::WorkforceAdministrator);
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
    }

    private function storeIdentity(): void
    {
        app(WorkerIdentities::class)->save($this->administrator, $this->worker, self::NUMBER, 'Jalan Mawar 1');
    }

    private function storeCard(User $uploader): PersonalFile
    {
        return app(WorkerFiles::class)->add($uploader, $this->worker, WorkerFileKind::IdentityCard, UploadedFile::fake()->image('ktp.jpg'), null);
    }

    public function test_the_number_is_unreadable_in_the_database_and_in_the_history(): void
    {
        $this->storeIdentity();

        $stored = (array) DB::table('worker_identities')->first();
        $this->assertStringNotContainsString(self::NUMBER, implode('|', $stored));
        $this->assertStringNotContainsString('Mawar', implode('|', $stored));
        // A plain hash of 16 digits could be reversed by trying them all.
        $this->assertNotSame(hash('sha256', self::NUMBER), $stored['identity_hash']);
        $this->assertStringNotContainsString(self::NUMBER, AuditLog::query()->get()->toJson());
    }

    public function test_the_number_appears_only_after_asking_and_that_is_recorded(): void
    {
        $this->storeIdentity();
        $url = route('workforce.workers.show', $this->worker);

        $this->actingAs($this->administrator)->get($url)->assertOk()->assertDontSee(self::NUMBER)->assertSee('Lihat');
        $this->assertDatabaseMissing(AuditLog::class, ['action' => 'opened']);

        Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $this->worker])
            ->call('revealIdentity')
            ->assertReturned(['number' => self::NUMBER, 'address' => 'Jalan Mawar 1'])
            ->assertDontSee(self::NUMBER);
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'opened', 'subject_type' => 'worker_identity', 'user_id' => $this->administrator->id, 'visible_with' => 'personal-data.view']);
    }

    public function test_a_supervisor_fills_in_an_empty_number_but_never_reads_or_replaces_one(): void
    {
        $page = Livewire::actingAs($this->supervisor)->test(WorkerShow::class, ['worker' => $this->worker]);
        $page->call('editIdentity')->assertDispatched('open-dialog', name: 'identity')
            ->set('identity_number', '9999.0101.0190.0001')->call('saveIdentity')->assertHasNoErrors()
            ->assertSet('identity_number', '');
        $this->assertSame(self::NUMBER, WorkerIdentity::query()->sole()->identity_number);

        $page->call('revealIdentity')->assertForbidden();
        Livewire::actingAs($this->supervisor)->test(WorkerShow::class, ['worker' => $this->worker])->call('editIdentity')->assertForbidden();
        Livewire::actingAs($this->supervisor)->test(WorkerShow::class, ['worker' => $this->worker])
            ->set('identity_number', '9999010101900002')->call('saveIdentity')->assertForbidden();
        $this->assertSame(self::NUMBER, WorkerIdentity::query()->sole()->identity_number);
    }

    public function test_an_identity_card_opens_only_for_the_right_people(): void
    {
        $card = $this->storeCard($this->administrator);
        $url = route('workforce.workers.file', [$this->worker, $card->id]);

        $this->actingAs($this->administrator)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        foreach ([$this->supervisor, $this->memberOf($this->project, DefaultRole::ProjectManager), $this->userWithRole(DefaultRole::FinanceOfficer)] as $other) {
            $this->actingAs($other)->get($url)->assertNotFound();
        }

        $this->assertSame(1, AuditLog::query()->where(['action' => 'opened', 'subject_type' => 'personal_file'])->count());
        $this->post(route('logout'));
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_people_may_check_the_file_that_they_handed_in(): void
    {
        $card = $this->storeCard($this->supervisor);

        $this->actingAs($this->supervisor)->get(route('workforce.workers.file', [$this->worker, $card->id]))->assertOk();
        $this->actingAs($this->supervisor)->get(route('workforce.workers.show', $this->worker))->assertSee('Buka');

        // Leaving the project ends that.
        $this->supervisor->projectMemberships()->delete();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->supervisor)->get(route('workforce.workers.file', [$this->worker, $card->id]))->assertForbidden();
    }

    public function test_a_file_cannot_be_opened_through_another_worker(): void
    {
        $card = $this->storeCard($this->administrator);

        $this->actingAs($this->administrator)->get(route('workforce.workers.file', [Worker::factory()->create(), $card->id]))->assertNotFound();
    }

    public function test_a_card_is_uploaded_and_removed_on_the_page_of_the_worker(): void
    {
        $page = Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $this->worker]);
        $page->call('addFile')->assertHasErrors(['file' => 'required'])
            ->set('file', UploadedFile::fake()->create('ktp.docx', 5, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
            ->call('addFile')->assertHasErrors('file')
            ->set('file', UploadedFile::fake()->image('ktp.jpg'))->call('addFile')->assertHasNoErrors()->assertRedirect();
        $card = PersonalFile::query()->sole();

        Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $this->worker])
            ->call('askToRemove', $card->id)->call('removeFile')->assertHasErrors(['remove_reason' => 'required'])
            ->set('remove_reason', 'Buram')->call('removeFile')->assertRedirect();

        $this->assertDatabaseEmpty(PersonalFile::class);
        Storage::disk('local')->assertMissing($card->path);
    }

    public function test_a_different_key_is_reported_instead_of_breaking_the_page(): void
    {
        $this->storeIdentity();
        $this->assertNull(app(CheckIdentities::class)->run());

        $other = new Encrypter(random_bytes(32), 'AES-256-CBC');
        Crypt::swap($other);
        WorkerIdentity::encryptUsing($other);

        $this->assertNotNull(app(CheckIdentities::class)->run());
        Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $this->worker])
            ->call('revealIdentity')->assertDispatched('toast', type: 'error');

        WorkerIdentity::encryptUsing(null);
    }
}
