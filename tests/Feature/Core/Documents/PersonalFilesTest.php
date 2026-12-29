<?php

namespace Tests\Feature\Core\Documents;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\Actions\UploadDocument;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\Models\PersonalFile;
use App\Core\Documents\PersonalFiles;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PersonalFilesTest extends TestCase
{
    private const CONTENT = "%PDF-1.4\nNIK 9999010101900001";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function scan(string $content = self::CONTENT): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('ktp.pdf', $content);
    }

    private function add(UploadedFile $file): PersonalFile
    {
        $owner = User::factory()->create();

        return app(PersonalFiles::class)->add($owner, $owner, 'identity_card', 'KTP, Budi (PK-0001)', $file);
    }

    public function test_a_personal_file_is_unreadable_on_the_server_and_every_opening_is_recorded(): void
    {
        $file = $this->add($this->scan());

        $this->assertStringNotContainsString('9999010101900001', (string) Storage::disk('local')->get($file->path));

        $response = app(PersonalFiles::class)->open($file, 'KTP, Budi (PK-0001)', download: false);

        $this->assertSame(self::CONTENT, $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'opened', 'subject_type' => 'personal_file', 'subject_id' => $file->id, 'visible_with' => 'personal-data.view']);
    }

    public function test_a_file_larger_than_one_part_survives_encryption(): void
    {
        $content = "%PDF-1.4\n".random_bytes(2 * 1024 * 1024 + 17);

        $file = $this->add($this->scan($content));

        $this->assertSame(strlen($content), $file->size);
        $this->assertTrue(app(PersonalFiles::class)->open($file, 'KTP', download: true)->getContent() === $content);
    }

    public function test_a_damaged_file_is_never_shown_as_a_real_one(): void
    {
        $file = $this->add($this->scan("%PDF-1.4\n".random_bytes(2 * 1024 * 1024)));
        $lines = explode("\n", (string) Storage::disk('local')->get($file->path));
        unset($lines[2]);
        Storage::disk('local')->put($file->path, implode("\n", $lines));

        $this->expectException(RuntimeException::class);

        app(PersonalFiles::class)->open($file, 'KTP', download: false);
    }

    public function test_only_photos_and_pdf_files_are_kept(): void
    {
        try {
            $this->add(UploadedFile::fake()->create('ktp.docx', 5, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
            $this->fail('A Word file must be refused.');
        } catch (BusinessRuleViolation) {
            $this->assertDatabaseEmpty(PersonalFile::class);
            $this->assertSame([], Storage::disk('local')->allFiles('documents'));
        }
    }

    public function test_removing_a_file_deletes_it_from_the_server_and_keeps_the_history(): void
    {
        $file = $this->add($this->scan());

        app(PersonalFiles::class)->remove($file, 'KTP, Budi (PK-0001)', 'Salah unggah');

        Storage::disk('local')->assertMissing($file->path);
        $this->assertModelMissing($file);
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'deleted', 'subject_type' => 'personal_file', 'note' => 'Salah unggah']);
    }

    public function test_a_removal_that_fails_keeps_the_file(): void
    {
        $file = $this->add($this->scan());

        try {
            DB::transaction(function () use ($file): void {
                app(PersonalFiles::class)->remove($file, 'KTP', 'Salah unggah');

                throw new RuntimeException;
            });
        } catch (RuntimeException) {
            Storage::disk('local')->assertExists($file->path);
            $this->assertDatabaseHas(PersonalFile::class, ['id' => $file->id]);
        }
    }

    public function test_a_project_document_with_personal_data_is_encrypted_and_still_opens(): void
    {
        $project = Project::factory()->create();
        $administrator = $this->memberOf($project, DefaultRole::WorkforceAdministrator);
        $this->actingAs($administrator);
        $details = ['title' => 'KTP mandor', 'category' => DocumentCategory::Identity, 'confidentiality' => DocumentConfidentiality::PersonalData, 'reference_number' => null, 'document_date' => null];

        $identity = app(UploadDocument::class)->handle($administrator, $project, $details, $this->scan());
        $letter = app(UploadDocument::class)->handle($administrator, $project, [...$details, 'category' => DocumentCategory::Letter, 'confidentiality' => DocumentConfidentiality::ProjectTeam], $this->scan());

        $this->assertStringNotContainsString('NIK', (string) Storage::disk('local')->get($identity->latestVersion->path));
        $this->assertStringContainsString('NIK', (string) Storage::disk('local')->get($letter->latestVersion->path));

        app(ChangeDocument::class)->updateDetails($administrator, $letter, $details);

        $this->assertStringNotContainsString('NIK', (string) Storage::disk('local')->get($letter->latestVersion->path));

        foreach ([$identity, $letter] as $document) {
            $this->assertSame(self::CONTENT, $this->get(route('projects.documents.file', [$project, $document, 1]))->assertOk()->getContent());
        }
    }
}
