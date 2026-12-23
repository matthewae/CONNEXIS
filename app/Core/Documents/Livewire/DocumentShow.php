<?php

namespace App\Core\Documents\Livewire;

use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\Attachable;
use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFileType;
use App\Core\Documents\Models\Document;
use App\Core\Documents\Models\DocumentVersion;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class DocumentShow extends Component
{
    use ShowsBusinessRules, WithFileUploads;

    #[Locked]
    public Project $project;

    #[Locked]
    public Document $document;

    public ?TemporaryUploadedFile $file = null;

    public string $note = '';

    public string $reason = '';

    public function submitForApproval(ChangeDocument $change): void
    {
        $change->submitForApproval(auth()->user(), $this->document);

        $this->reload('Dokumen diajukan. Penyetuju sudah diberi tahu.');
    }

    public function addVersion(ChangeDocument $change, UploadLimit $limit): void
    {
        $data = $this->validate([
            'file' => ['required', new AllowedDocumentFile, "max:{$limit->kilobytes()}"],
            'note' => ['required', 'string', 'max:300'],
        ], ['file.required' => 'Pilih berkasnya dulu, lalu tunggu sampai selesai diunggah.'], ['file' => 'berkas', 'note' => 'yang berubah']);

        $change->addVersion(auth()->user(), $this->document, $data['file'], $data['note']);

        $this->reload('Versi baru disimpan. Versi lama tetap tersedia.');
    }

    public function void(ChangeDocument $change): void
    {
        $data = $this->validate(['reason' => ['required', 'string', 'max:300']], attributes: ['reason' => 'alasan']);

        $change->void(auth()->user(), $this->document, $data['reason']);

        $this->reload('Dokumen dibatalkan.');
    }

    public function render(DocumentAccess $access, UploadLimit $limit): View
    {
        $user = auth()->user();
        abort_unless($this->document->project_id === $this->project->id && $access->canOpen($user, $this->document), 404);

        $versions = $this->document->versions()->with('uploader')->orderByDesc('version')->get();
        $latest = $versions->firstOrFail();
        $transaction = $this->document->attachment?->attachable;

        return view('documents.show', [
            'canChange' => $access->canChange($user, $this->document),
            'canVoid' => $access->canVoid($user, $this->document),
            'versions' => $versions,
            'readable' => $versions->filter(fn (DocumentVersion $version): bool => $access->canOpenFile($user, $this->document, $version))->modelKeys(),
            'latest' => $latest,
            'transaction' => $transaction instanceof Attachable ? $transaction : null,
            'canOpenTransaction' => $transaction instanceof Attachable && $transaction->canBeOpenedBy($user),
            'showsPreview' => $access->canOpenFile($user, $this->document, $latest) && $latest->fileType()->isImage() && $this->document->confidentiality !== DocumentConfidentiality::PersonalData,
            'accept' => DocumentFileType::accept(),
            'maxBytes' => $limit->bytes(),
        ])->title($this->document->title);
    }

    /**
     * A full page load also refreshes the menu, which counts what waits for approval.
     */
    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('projects.documents.show', [$this->project, $this->document]);
    }
}
