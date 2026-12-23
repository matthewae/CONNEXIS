<?php

namespace App\Core\Documents\Actions;

use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\DocumentRegister;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Models\Document;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Adds files to a transaction and takes them away again. The transaction decides who may do so.
 */
final class ManageAttachments
{
    public function __construct(private readonly DocumentRegister $register) {}

    /**
     * @param  string|null  $referenceNumber  number printed on the paper itself
     * @param  string|null  $date  date printed on the paper itself
     */
    public function add(User $actor, Model&Attachable $subject, AttachmentKind $kind, UploadedFile $file, ?string $referenceNumber = null, ?string $date = null): Document
    {
        if (! $subject->acceptsAttachmentsFrom($actor)) {
            throw new AuthorizationException;
        }

        if (! in_array($kind, $subject->attachmentKinds(), true)) {
            throw new BusinessRuleViolation("{$kind->label()} tidak bisa dilampirkan di sini.");
        }

        return $this->register->add($actor, $subject->loadMissing('project')->project, [
            'title' => "{$kind->label()}, {$subject->attachmentLabel()}",
            'category' => $kind->category(),
            'confidentiality' => $kind->confidentiality(),
            'reference_number' => $referenceNumber,
            'document_date' => $date,
        ], DocumentStatus::Attached, $file, fn (Document $document) => $subject->attachments()->create([
            'document_id' => $document->id,
            'kind' => $kind,
        ]));
    }

    /**
     * The document stays in the register as voided, so that the history keeps the file.
     */
    public function remove(User $actor, Model&Attachable $subject, int $attachmentId): void
    {
        DB::transaction(function () use ($actor, $subject, $attachmentId): void {
            $attachment = $subject->attachments()->with('document')->lockForUpdate()->findOrFail($attachmentId);

            if (! $subject->acceptsAttachmentsFrom($actor)) {
                throw new AuthorizationException;
            }

            if ($subject->keepsAttachments()) {
                throw new BusinessRuleViolation('Lampiran transaksi yang sudah selesai adalah bukti, jadi tidak bisa dihapus. Unggah versi barunya bila ada yang salah.');
            }

            $attachment->document->update(['status' => DocumentStatus::Voided]);
            $attachment->document->recordAudit('voided', note: "Dilepas dari {$subject->attachmentLabel()}.");
            $attachment->delete();
        });
    }
}
