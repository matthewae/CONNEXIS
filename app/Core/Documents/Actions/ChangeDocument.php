<?php

namespace App\Core\Documents\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFiles;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Models\Document;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Everything that can happen to a stored document. Each change locks the document first, so that it
 * cannot be edited while someone else is approving it.
 */
final class ChangeDocument
{
    public function __construct(
        private readonly DocumentAccess $access,
        private readonly DocumentFiles $files,
        private readonly SubmitForApproval $submit,
    ) {}

    /**
     * @param  array{title: string, category: DocumentCategory, confidentiality: DocumentConfidentiality, reference_number: ?string, document_date: ?string}  $data
     */
    public function updateDetails(User $actor, Document $document, array $data): Document
    {
        return DB::transaction(function () use ($actor, $document, $data): Document {
            $document = $this->lock($actor, $document);

            if (! $document->status->isOpen()) {
                throw new BusinessRuleViolation('Keterangan dokumen hanya bisa diubah sebelum diajukan atau setelah ditolak.');
            }

            if ($data['confidentiality'] !== $document->confidentiality && ! $this->access->holdsLevel($actor, $document)) {
                throw new BusinessRuleViolation('Aksesnya hanya bisa diubah oleh orang yang boleh membuka tingkat ini. Bila salah pilih, batalkan dokumen ini lalu unggah ulang.');
            }

            if (! $data['category']->allows($data['confidentiality'])) {
                throw new BusinessRuleViolation('KTP dan data pekerja selalu disimpan sebagai data pribadi.');
            }

            $document->update($data);

            if ($document->confidentiality === DocumentConfidentiality::PersonalData) {
                DB::afterCommit(fn () => $this->files->protect($document));
            }

            return $document;
        });
    }

    /**
     * An approved document needs approval again after its file changed. An attachment stays one.
     */
    public function addVersion(User $actor, Document $document, UploadedFile $file, string $note): Document
    {
        return $this->files->store($actor, $file, $note, function (Closure $attach) use ($actor, $document, $note): Document {
            $document = $this->lock($actor, $document);

            if (! $document->status->acceptsNewVersion()) {
                throw new BusinessRuleViolation(match ($document->status) {
                    DocumentStatus::Pending => 'Dokumen ini sedang diperiksa. Tarik pengajuannya dulu sebelum mengganti berkas.',
                    DocumentStatus::Issued => 'PDF yang sudah diterbitkan tidak bisa diganti. Buat revisinya di halaman Laporan.',
                    default => 'Dokumen yang dibatalkan tidak menerima versi baru.',
                });
            }

            $number = (int) $document->versions()->max('version') + 1;
            $version = $attach($document, $number);
            $document->update(['status' => $document->status === DocumentStatus::Attached ? DocumentStatus::Attached : DocumentStatus::Draft]);
            $document->recordAudit('version_added', after: ['version' => $number, 'file' => $version->original_name], note: $note);

            return $document;
        });
    }

    public function submitForApproval(User $actor, Document $document): Document
    {
        return DB::transaction(function () use ($actor, $document): Document {
            $document = $this->lock($actor, $document);

            if (! $document->status->isOpen()) {
                throw new BusinessRuleViolation('Dokumen ini sudah diajukan atau sudah selesai diproses.');
            }

            $this->submit->handle($actor, $document);
            $document->update(['status' => DocumentStatus::Pending]);

            return $document;
        });
    }

    /**
     * Documents are never deleted. A voided one stays readable with its reason.
     */
    public function void(User $actor, Document $document, string $reason): Document
    {
        return DB::transaction(function () use ($actor, $document, $reason): Document {
            $document = $this->lock($actor, $document);

            if (! $document->status->acceptsNewVersion()) {
                throw new BusinessRuleViolation(match ($document->status) {
                    DocumentStatus::Pending => 'Tarik pengajuannya dulu sebelum membatalkan dokumen.',
                    DocumentStatus::Issued => 'PDF yang sudah diterbitkan tidak bisa dibatalkan. Buat revisinya di halaman Laporan.',
                    default => 'Dokumen ini sudah dibatalkan.',
                });
            }

            if (! $this->access->canVoid($actor, $document)) {
                throw new BusinessRuleViolation($document->status === DocumentStatus::Attached
                    ? 'Dokumen ini lampiran sebuah transaksi. Lepaskan dari halaman transaksinya.'
                    : 'Dokumen yang sudah disetujui hanya bisa dibatalkan oleh pengelola proyek.');
            }

            $document->update(['status' => DocumentStatus::Voided]);
            $document->recordAudit('voided', note: $reason);

            return $document;
        });
    }

    private function lock(User $actor, Document $document): Document
    {
        $locked = Document::query()->with('project')->lockForUpdate()->findOrFail($document->id);

        if (! $this->access->canChange($actor, $locked)) {
            throw new AuthorizationException;
        }

        return $locked;
    }
}
