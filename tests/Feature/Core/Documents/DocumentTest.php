<?php

namespace Tests\Feature\Core\Documents;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Livewire\DocumentForm;
use App\Core\Documents\Livewire\DocumentIndex;
use App\Core\Documents\Livewire\DocumentShow;
use App\Core\Documents\Models\Document;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->project = Project::factory()->create(['code' => 'RUKO-TS']);
    }

    private function pdf(string $name = 'scan 001.pdf', int $kilobytes = 20): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
    }

    private function form(User $user, ?Document $document = null): Testable
    {
        return Livewire::actingAs($user)->test(DocumentForm::class, array_filter(['project' => $this->project, 'document' => $document]));
    }

    private function document(DocumentConfidentiality $confidentiality = DocumentConfidentiality::ProjectTeam, DocumentStatus $status = DocumentStatus::Draft, ?User $author = null): Document
    {
        return Document::factory()->for($this->project)->confidential($confidentiality)
            ->create(['status' => $status, ...($author ? ['created_by' => $author->id] : [])]);
    }

    private function fileUrl(Document $document, int $version = 1): string
    {
        return "/proyek/{$this->project->code}/dokumen/{$document->id}/berkas/{$version}";
    }

    public function test_an_uploaded_document_gets_a_number_and_is_kept_on_the_private_disk(): void
    {
        $supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);

        $this->form($supervisor)
            ->set('file', $this->pdf())
            ->set(['title' => 'Berita acara pengukuran', 'category' => 'minutes', 'reference_number' => 'BA/01', 'document_date' => '2026-12-20'])
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $document = Document::query()->with('latestVersion')->sole();
        $this->assertStringStartsWith('001/DOK/RUKO-TS/', $document->number);
        $this->assertSame(DocumentStatus::Draft, $document->status);
        $this->assertSame('scan 001.pdf', $document->latestVersion->original_name);
        $this->assertMatchesRegularExpression('#^documents/\d{4}/\d{2}/[0-9a-z]{26}\.pdf$#', $document->latestVersion->path);
        Storage::disk('local')->assertExists($document->latestVersion->path);
        $this->assertSame([], Storage::disk(FileUploadConfiguration::disk())->allFiles('livewire-tmp'), 'The temporary copy must be removed.');
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'created', 'subject_type' => 'document', 'subject_id' => $document->id, 'project_id' => $this->project->id]);
    }

    public function test_an_unsupported_or_oversized_file_is_refused(): void
    {
        $supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        Setting::query()->create(['key' => 'documents.max_size', 'value' => 1, 'effective_from' => today()]);

        $form = $this->form($supervisor)->set(['title' => 'Berkas', 'category' => 'other']);
        $form->call('save')->assertHasErrors('file');
        $form->set('file', UploadedFile::fake()->create('alat.exe', 10, 'application/x-msdownload'))->call('save')->assertHasErrors('file');
        $form->set('file', $this->pdf(kilobytes: 1100))->call('save')->assertHasErrors('file');

        $this->assertDatabaseEmpty(Document::class);
    }

    /**
     * A fake upload is recognized by its name, so these are real files on the disk.
     */
    #[TestWith(['foto.jpg', '<?php echo 1;'])]
    #[TestWith(['foto.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'])]
    #[TestWith(['kontrak.pdf', '<html><script>alert(1)</script></html>'])]
    #[TestWith(['foto.php', "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR"])]
    public function test_a_file_that_is_not_what_its_name_says_is_refused(string $name, string $content): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'connexis');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => unlink($path));

        $validator = Validator::make(['file' => new UploadedFile($path, $name, test: true)], ['file' => new AllowedDocumentFile]);

        $this->assertTrue($validator->fails());
    }

    public function test_the_size_limit_never_promises_more_than_the_server_accepts(): void
    {
        Setting::query()->create(['key' => 'documents.max_size', 'value' => 50, 'effective_from' => today()]);

        $this->assertSame(min(50 * 1024 * 1024, UploadLimit::serverBytes()), app(UploadLimit::class)->bytes());
        $this->assertLessThanOrEqual(ini_parse_quantity((string) ini_get('upload_max_filesize')), app(UploadLimit::class)->bytes());
    }

    #[TestWith(['contract', 'client_prices'])]
    #[TestWith(['budget', 'client_prices'])]
    #[TestWith(['receipt', 'internal_prices'])]
    #[TestWith(['identity', 'personal_data'])]
    #[TestWith(['drawing', 'project_team'])]
    public function test_the_category_suggests_who_may_open_the_document(string $category, string $confidentiality): void
    {
        $this->form($this->memberOf($this->project, DefaultRole::SiteSupervisor))
            ->set('category', $category)
            ->assertSet('confidentiality', $confidentiality);
    }

    public function test_identity_cards_cannot_be_stored_with_open_access(): void
    {
        $this->form($this->memberOf($this->project, DefaultRole::WorkforceAdministrator))
            ->set('file', $this->pdf())
            ->set(['title' => 'KTP mandor', 'category' => 'identity', 'confidentiality' => 'project_team'])
            ->call('save');

        $this->assertDatabaseEmpty(Document::class);
        $this->assertSame([], Storage::disk('local')->allFiles('documents'));
    }

    #[TestWith([DocumentConfidentiality::ClientPrices, DefaultRole::ProjectManager, DefaultRole::SiteSupervisor])]
    #[TestWith([DocumentConfidentiality::InternalPrices, DefaultRole::ProcurementOfficer, DefaultRole::WarehouseOfficer])]
    #[TestWith([DocumentConfidentiality::PersonalData, DefaultRole::WorkforceAdministrator, DefaultRole::ProjectManager])]
    public function test_a_protected_document_is_invisible_to_other_team_members(DocumentConfidentiality $confidentiality, DefaultRole $allowed, DefaultRole $refused): void
    {
        $document = $this->document($confidentiality);
        $page = "/proyek/{$this->project->code}/dokumen";

        $this->actingAs($this->memberOf($this->project, $allowed));
        $this->get($page)->assertOk()->assertSee($document->title);
        $this->get("{$page}/{$document->id}")->assertOk();
        $this->get($this->fileUrl($document))->assertOk();

        $this->actingAs($this->memberOf($this->project, $refused));
        $this->get($page)->assertOk()->assertDontSee($document->title);
        $this->get("{$page}/{$document->id}")->assertNotFound();
        $this->get($this->fileUrl($document))->assertNotFound();
    }

    public function test_an_uploader_keeps_access_to_their_own_files_but_not_to_later_versions_of_others(): void
    {
        $warehouse = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $receipt = $this->document(DocumentConfidentiality::InternalPrices, author: $warehouse);
        app(ChangeDocument::class)->addVersion($this->memberOf($this->project, DefaultRole::ProjectManager), $receipt, $this->pdf(), 'Ditambah rincian harga');

        $this->actingAs($warehouse);
        $this->get("/proyek/{$this->project->code}/dokumen/{$receipt->id}")->assertOk()->assertSee('Akses terbatas');
        $this->get($this->fileUrl($receipt))->assertOk();
        $this->get($this->fileUrl($receipt, 2))->assertNotFound();

        $this->form($warehouse, $receipt->fresh())->set(['confidentiality' => 'project_team'])->call('save')->assertNoRedirect();
        $this->assertSame(DocumentConfidentiality::InternalPrices, $receipt->fresh()?->confidentiality);
    }

    public function test_opening_personal_data_is_recorded_for_people_who_may_see_personal_data(): void
    {
        $document = $this->document(DocumentConfidentiality::PersonalData);
        $reader = $this->memberOf($this->project, DefaultRole::WorkforceAdministrator);

        $this->actingAs($reader)->get($this->fileUrl($document))->assertOk();

        $this->assertDatabaseHas(AuditLog::class, ['action' => 'opened', 'user_id' => $reader->id, 'subject_id' => $document->id, 'visible_with' => 'personal-data.view']);
    }

    public function test_a_file_is_sent_in_a_way_that_cannot_run_in_the_browser(): void
    {
        $document = $this->document();
        $user = $this->memberOf($this->project, DefaultRole::SiteSupervisor);

        $response = $this->actingAs($user)->get($this->fileUrl($document))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));

        $download = $this->get($this->fileUrl($document).'?unduh=1')->assertOk();
        $this->assertStringStartsWith('attachment', (string) $download->headers->get('Content-Disposition'));

        $document->versions()->update(['path' => 'documents/test/surat.docx']);
        Storage::disk('local')->put('documents/test/surat.docx', 'isi');
        $this->assertStringStartsWith('attachment', (string) $this->get($this->fileUrl($document))->assertOk()->headers->get('Content-Disposition'));
    }

    public function test_a_file_is_reachable_only_through_its_own_project_and_after_signing_in(): void
    {
        $document = $this->document();
        $this->get($this->fileUrl($document))->assertRedirect('/masuk');

        $other = Project::factory()->create();
        $this->actingAs($this->memberOf($other, DefaultRole::ProjectManager));
        $this->get($this->fileUrl($document))->assertNotFound();
        $this->get("/proyek/{$other->code}/dokumen/{$document->id}")->assertNotFound();
        $this->get("/proyek/{$other->code}/dokumen/{$document->id}/berkas/1")->assertNotFound();
        $this->get("/storage/{$document->versions()->firstOrFail()->path}")->assertNotFound();
    }

    public function test_only_employees_may_upload_a_temporary_file(): void
    {
        $url = Livewire::actingAs($this->memberOf($this->project, DefaultRole::SiteSupervisor))
            ->test(DocumentForm::class, ['project' => $this->project])
            ->call('_startUpload', 'file', [['name' => 'a.pdf', 'size' => 10, 'type' => 'application/pdf']], false)
            ->effects['dispatches'][0]['params']['url'];
        auth()->logout();

        $this->post($url, ['files' => [$this->pdf()]])->assertRedirect('/masuk');
    }

    public function test_a_new_version_keeps_the_old_file_and_needs_approval_again(): void
    {
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $document = $this->document(status: DocumentStatus::Approved);

        $page = Livewire::actingAs($manager)->test(DocumentShow::class, ['project' => $this->project, 'document' => $document]);
        $page->set('file', $this->pdf('revisi.pdf'))->call('addVersion')->assertHasErrors('note');
        $page->set('note', 'Volume atap diperbaiki')->call('addVersion')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(DocumentStatus::Draft, $document->fresh()?->status);
        $this->assertSame([1, 2], $document->versions()->orderBy('version')->pluck('version')->all());
        $this->get($this->fileUrl($document))->assertOk();
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'version_added', 'subject_id' => $document->id, 'note' => 'Volume atap diperbaiki']);
    }

    #[TestWith([DocumentStatus::Pending])]
    #[TestWith([DocumentStatus::Voided])]
    public function test_a_document_under_review_or_voided_does_not_change(DocumentStatus $status): void
    {
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $document = $this->document(status: $status);

        try {
            app(ChangeDocument::class)->addVersion($manager, $document, $this->pdf(), 'Revisi');
            $this->fail('The version should be refused.');
        } catch (BusinessRuleViolation) {
            $this->assertSame(1, $document->versions()->count());
            $this->assertCount(1, Storage::disk('local')->allFiles('documents'), 'The refused file must not stay on the disk.');
        }

        $this->actingAs($manager)->get("/proyek/{$this->project->code}/dokumen/{$document->id}/ubah")->assertForbidden();
        $this->expectException(BusinessRuleViolation::class);
        app(ChangeDocument::class)->void($manager, $document, 'Salah unggah');
    }

    public function test_details_can_be_corrected_before_submission(): void
    {
        $author = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $document = $this->document(author: $author);

        $this->form($author, $document)->assertSet('title', $document->title)
            ->set(['title' => 'Surat pengantar material'])->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame('Surat pengantar material', $document->fresh()?->title);
        $this->assertSame($document->number, $document->fresh()->number);
    }

    public function test_only_the_uploader_or_a_project_manager_may_change_a_document(): void
    {
        $document = $this->document();
        $colleague = $this->memberOf($this->project, DefaultRole::SiteSupervisor);

        $this->actingAs($colleague)->get("/proyek/{$this->project->code}/dokumen/{$document->id}")->assertOk()->assertDontSee('Versi baru');
        $this->get("/proyek/{$this->project->code}/dokumen/{$document->id}/ubah")->assertForbidden();

        app(ChangeDocument::class)->void($this->memberOf($this->project, DefaultRole::ProjectManager), $document, 'Salah unggah');
        $this->assertSame(DocumentStatus::Voided, $document->fresh()?->status);

        $this->expectException(AuthorizationException::class);
        app(ChangeDocument::class)->void($colleague, $document, 'Coba-coba');
    }

    public function test_the_uploader_cannot_void_an_approved_document(): void
    {
        $author = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $document = $this->document(status: DocumentStatus::Approved, author: $author);

        $this->actingAs($author)->get("/proyek/{$this->project->code}/dokumen/{$document->id}")->assertOk()->assertDontSee('Batalkan dokumen ini');

        $this->expectException(BusinessRuleViolation::class);
        app(ChangeDocument::class)->void($author, $document, 'Tidak jadi');
    }

    public function test_an_error_disappears_once_its_field_is_corrected(): void
    {
        $this->form($this->memberOf($this->project, DefaultRole::SiteSupervisor))
            ->call('save')->assertHasErrors(['file', 'title', 'category'])
            ->set('file', $this->pdf())->assertHasNoErrors('file')
            ->set('title', 'Surat')->assertHasNoErrors('title')->assertHasErrors('category');
    }

    public function test_a_voided_document_stays_readable_but_leaves_the_default_list(): void
    {
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $document = $this->document();
        $page = Livewire::actingAs($manager)->test(DocumentShow::class, ['project' => $this->project, 'document' => $document]);
        $page->call('void')->assertHasErrors('reason');
        $page->set('reason', 'Salah unggah')->call('void')->assertHasNoErrors()->assertRedirect();

        $this->get($this->fileUrl($document))->assertOk();
        Livewire::actingAs($manager)->test(DocumentIndex::class, ['project' => $this->project])
            ->assertDontSee($document->title)
            ->set('status', 'voided')->call('filter')->assertSee($document->title);
    }

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        Document::factory()->for($this->project)->create(['title' => 'Surat pesanan besi', 'category' => DocumentCategory::Letter]);
        Document::factory()->for($this->project)->create(['title' => 'Denah lantai 1', 'category' => DocumentCategory::Drawing, 'reference_number' => 'AR-01']);

        Livewire::actingAs($this->memberOf($this->project, DefaultRole::SiteSupervisor))->test(DocumentIndex::class, ['project' => $this->project])
            ->set('search', 'AR-01')->call('filter')->assertSee('Denah lantai 1')->assertDontSee('Surat pesanan besi')
            ->call('clearFilters')->set('category', 'letter')->call('filter')->assertSee('Surat pesanan besi')->assertDontSee('Denah lantai 1')
            ->set('category', 'photo')->call('filter')->assertSee('Tidak ada dokumen yang cocok');
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_a_file_that_does_not_fit_on_the_disk_is_not_kept(bool $startsToFit): void
    {
        $disk = Storage::disk('local');
        $form = $this->form($this->memberOf($this->project, DefaultRole::SiteSupervisor))->set('file', UploadedFile::fake()->createWithContent('surat.pdf', '%PDF-1.4 '.str_repeat('isi ', 500)))
            ->set(['title' => 'Surat', 'category' => 'letter']);

        $full = Mockery::mock($disk)->makePartial();
        $full->shouldReceive('put')->andReturnUsing(fn (string $path): bool => $startsToFit && $disk->put($path, '%PDF') && false);
        Storage::set('local', $full);

        $form->call('save')->assertDispatched('toast', type: 'error');

        $this->assertSame([], $disk->allFiles('documents'));
        $this->assertDatabaseEmpty(Document::class);
    }

    public function test_the_file_is_removed_when_the_document_cannot_be_registered(): void
    {
        Document::creating(fn () => throw new RuntimeException('database is down'));

        try {
            $this->form($this->memberOf($this->project, DefaultRole::SiteSupervisor))->set('file', $this->pdf())
                ->set(['title' => 'Surat', 'category' => 'letter'])->call('save');
            $this->fail('The failure should not be hidden.');
        } catch (RuntimeException) {
            $this->assertSame([], Storage::disk('local')->allFiles('documents'));
            $this->assertDatabaseEmpty(Document::class);
        }
    }
}
