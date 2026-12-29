<?php

namespace App\Core\Documents\Livewire;

use App\Core\Documents\Actions\ManageAttachments;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentFileType;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The files of one transaction, for use on the page of that transaction:
 * <livewire:documents::attachment-panel :subject="$order" />
 */
class AttachmentPanel extends Component
{
    use ShowsBusinessRules, WithFileUploads;

    #[Locked]
    public Model $subject;

    public string $kind = '';

    public ?TemporaryUploadedFile $file = null;

    public string $reference_number = '';

    public function mount(): void
    {
        $this->kind = $this->attachable()->attachmentKinds()[0]->value;
    }

    public function add(ManageAttachments $attachments, UploadLimit $limit): void
    {
        $subject = $this->attachable();
        $data = $this->validate([
            'kind' => ['required', Rule::enum(AttachmentKind::class)->only($subject->attachmentKinds())],
            'file' => ['required', new AllowedDocumentFile, "max:{$limit->kilobytes()}"],
            'reference_number' => ['nullable', 'string', 'max:100'],
        ], ['file.required' => 'Pilih berkasnya dulu, lalu tunggu sampai selesai diunggah.'], ['kind' => 'jenis lampiran', 'file' => 'berkas', 'reference_number' => 'nomor']);

        $kind = AttachmentKind::from($data['kind']);
        $attachments->add(auth()->user(), $subject, $kind, $data['file'], $data['reference_number'] ?: null);

        $this->reload("{$kind->label()} dilampirkan.");
    }

    public function remove(int $attachmentId, ManageAttachments $attachments): void
    {
        $attachments->remove(auth()->user(), $this->attachable(), $attachmentId);

        $this->reload('Lampiran dilepas.');
    }

    public function render(DocumentAccess $access, UploadLimit $limit): View
    {
        $user = auth()->user();
        $subject = $this->attachable();
        $canAdd = $subject->acceptsAttachmentsFrom($user);
        $project = $subject->loadMissing('project')->project;
        $rows = $subject->attachments()->with('document.latestVersion', 'document.author')->oldest('id')->get();

        return view('documents.attachments', [
            'project' => $project,
            'rows' => $rows,
            'readable' => $rows->filter(fn ($row): bool => $access->canOpenFile($user, $row->document->setRelation('project', $project), $row->document->latestVersion))->modelKeys(),
            'canAdd' => $canAdd,
            'canRemove' => $canAdd && ! $subject->keepsAttachments(),
            'kinds' => $subject->attachmentKinds(),
            'accept' => DocumentFileType::accept(),
            'maxBytes' => $limit->bytes(),
        ]);
    }

    private function attachable(): Model&Attachable
    {
        abort_unless($this->subject instanceof Attachable && $this->subject->canBeOpenedBy(auth()->user()), 404);

        return $this->subject;
    }

    /**
     * The page around this panel may depend on the attachments, for example to finish a receipt.
     */
    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirect($this->attachable()->attachmentUrl());
    }
}
