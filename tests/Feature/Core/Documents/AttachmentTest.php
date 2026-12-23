<?php

namespace Tests\Feature\Core\Documents;

use App\Core\Access\DefaultRole;
use App\Core\Documents\Actions\ManageAttachments;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFiles;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Livewire\AttachmentPanel;
use App\Core\Documents\Livewire\DocumentIndex;
use App\Core\Documents\Livewire\DocumentShow;
use App\Core\Documents\Models\Attachment;
use App\Core\Documents\Models\Document;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\PurchaseOrderStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    private Project $project;

    private User $supervisor;

    private Requisition $requisition;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DocumentFiles::DISK);
        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->requisition = Requisition::factory()->for($this->project)->withItem()->create();
    }

    private function attach(User $user, AttachmentKind $kind = AttachmentKind::Photo): Document
    {
        return app(ManageAttachments::class)->add($user, $this->requisition, $kind, UploadedFile::fake()->image('retak.jpg'));
    }

    public function test_a_file_added_on_the_page_of_a_transaction_is_registered_as_its_document(): void
    {
        Livewire::actingAs($this->supervisor)->test(AttachmentPanel::class, ['subject' => $this->requisition])
            ->set('kind', AttachmentKind::Specification->value)
            ->set('file', UploadedFile::fake()->create('gambar.pdf', 120, 'application/pdf'))
            ->set('reference_number', 'GBR-12')
            ->call('add')
            ->assertHasNoErrors()
            ->assertRedirect($this->requisition->attachmentUrl());

        $document = $this->requisition->attachments()->firstOrFail()->document;
        $this->assertSame([DocumentStatus::Attached, 'GBR-12', $this->project->id], [$document->status, $document->reference_number, $document->project_id]);
        Storage::disk(DocumentFiles::DISK)->assertExists($document->latestVersion->path);

        $this->actingAs($this->supervisor)->get(route('projects.documents.show', [$this->project, $document]))
            ->assertOk()
            ->assertSee($this->requisition->number)
            ->assertDontSee('Ajukan persetujuan');
    }

    public function test_attachments_stay_out_of_the_default_document_list(): void
    {
        $this->attach($this->supervisor);

        Livewire::actingAs($this->supervisor)->test(DocumentIndex::class, ['project' => $this->project])
            ->assertDontSee('Foto barang')
            ->set('status', DocumentStatus::Attached->value)->call('filter')
            ->assertSee('Foto barang');
    }

    public function test_only_people_who_may_change_the_transaction_add_files(): void
    {
        $logistics = $this->memberOf($this->project, DefaultRole::LogisticsOfficer);

        Livewire::actingAs($logistics)->test(AttachmentPanel::class, ['subject' => $this->requisition])->assertDontSee('Tambah lampiran');

        $this->expectException(AuthorizationException::class);
        $this->attach($logistics);
    }

    public function test_the_panel_is_closed_to_people_outside_the_project(): void
    {
        $outsider = $this->memberOf(Project::factory()->create(), DefaultRole::SiteSupervisor);

        Livewire::actingAs($outsider)->test(AttachmentPanel::class, ['subject' => $this->requisition])->assertNotFound();
    }

    public function test_a_file_with_prices_stays_closed_to_people_who_may_not_see_prices(): void
    {
        $this->assertSame(DocumentConfidentiality::InternalPrices, AttachmentKind::Quotation->confidentiality());

        $officer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);
        $document = $this->attach($officer, AttachmentKind::Quotation);

        Livewire::actingAs($this->supervisor)->test(AttachmentPanel::class, ['subject' => $this->requisition])
            ->assertSee('Penawaran harga')
            ->assertSee('Akses terbatas');
        $this->actingAs($this->supervisor)->get(route('projects.documents.file', [$this->project, $document, 1]))->assertNotFound();
        $this->actingAs($officer)->get(route('projects.documents.file', [$this->project, $document, 1]))->assertOk();
    }

    public function test_a_file_can_be_taken_off_a_draft_and_stays_in_the_register(): void
    {
        $document = $this->attach($this->supervisor);

        app(ManageAttachments::class)->remove($this->supervisor, $this->requisition, $this->requisition->attachments()->firstOrFail()->id);

        $this->assertSame(0, Attachment::query()->count());
        $this->assertSame(DocumentStatus::Voided, $document->refresh()->status);
    }

    public function test_evidence_of_a_submitted_transaction_cannot_be_removed(): void
    {
        $order = PurchaseOrder::factory()->for($this->project)->status(PurchaseOrderStatus::Approved)->create();
        $officer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);
        app(ManageAttachments::class)->add($officer, $order, AttachmentKind::TaxInvoice, UploadedFile::fake()->image('faktur.jpg'));

        $this->expectException(BusinessRuleViolation::class);
        app(ManageAttachments::class)->remove($officer, $order, $order->attachments()->firstOrFail()->id);
    }

    public function test_an_attached_document_is_voided_only_through_its_transaction(): void
    {
        $document = $this->attach($this->supervisor);
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);

        Livewire::actingAs($manager)->test(DocumentShow::class, ['project' => $this->project, 'document' => $document])
            ->assertDontSee('Batalkan dokumen ini');
    }

    public function test_the_file_is_removed_when_the_transaction_around_it_fails(): void
    {
        try {
            DB::transaction(function (): void {
                $this->attach($this->supervisor);

                throw new RuntimeException('Gagal setelah berkas disimpan.');
            });
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertSame([], Storage::disk(DocumentFiles::DISK)->allFiles('documents'));
        $this->assertSame(0, Document::query()->count());
    }
}
