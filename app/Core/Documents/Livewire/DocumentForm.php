<?php

namespace App\Core\Documents\Livewire;

use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\Actions\UploadDocument;
use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFileType;
use App\Core\Documents\Models\Document;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Uploads a new document, or corrects the details of an existing one.
 */
class DocumentForm extends Component
{
    use ShowsBusinessRules, WithFileUploads;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?Document $document = null;

    public string $title = '';

    public string $category = '';

    public string $confidentiality = DocumentConfidentiality::ProjectTeam->value;

    public string $reference_number = '';

    public string $document_date = '';

    public ?TemporaryUploadedFile $file = null;

    public function mount(DocumentAccess $access, ?Document $document = null): void
    {
        $this->authorize('documents.manage', $this->project);

        if (! $document?->exists) {
            return;
        }

        abort_unless($document->project_id === $this->project->id && $access->canOpen(auth()->user(), $document), 404);
        abort_unless($access->canChange(auth()->user(), $document) && $document->status->isOpen(), 403);

        $this->document = $document;
        $this->fill([
            'title' => $document->title,
            'category' => $document->category->value,
            'confidentiality' => $document->confidentiality->value,
            'reference_number' => (string) $document->reference_number,
            'document_date' => (string) $document->document_date?->toDateString(),
        ]);
    }

    /**
     * Protect contracts, receipts, and identity cards without the uploader having to think about it.
     */
    public function updatedCategory(): void
    {
        $this->confidentiality = (DocumentCategory::tryFrom($this->category)?->defaultConfidentiality() ?? DocumentConfidentiality::ProjectTeam)->value;
    }

    public function save(UploadDocument $upload, ChangeDocument $change, UploadLimit $limit): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(DocumentCategory::class)],
            'confidentiality' => ['required', Rule::enum(DocumentConfidentiality::class)],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'document_date' => ['nullable', 'date_format:Y-m-d'],
            'file' => $this->document === null ? ['required', new AllowedDocumentFile, "max:{$limit->kilobytes()}"] : [],
        ], [
            'file.required' => 'Pilih berkasnya dulu, lalu tunggu sampai selesai diunggah.',
            'document_date.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['title' => 'judul', 'category' => 'kategori', 'confidentiality' => 'yang boleh membuka', 'file' => 'berkas']);

        $details = [
            'title' => $data['title'],
            'category' => DocumentCategory::from($data['category']),
            'confidentiality' => DocumentConfidentiality::from($data['confidentiality']),
            'reference_number' => $data['reference_number'] === '' ? null : $data['reference_number'],
            'document_date' => $data['document_date'] === '' ? null : $data['document_date'],
        ];

        $document = $this->document === null
            ? $upload->handle(auth()->user(), $this->project, $details, $data['file'])
            : $change->updateDetails(auth()->user(), $this->document, $details);

        session()->flash('toast', "{$document->title} disimpan.");
        $this->redirectRoute('projects.documents.show', [$this->project, $document]);
    }

    public function render(UploadLimit $limit): View
    {
        return view('documents.form', [
            'categories' => DocumentCategory::cases(),
            'levels' => DocumentConfidentiality::cases(),
            'accept' => DocumentFileType::accept(),
            'maxBytes' => $limit->bytes(),
        ])->title($this->document === null ? 'Unggah dokumen' : 'Ubah keterangan dokumen');
    }
}
