<?php

namespace App\Core\Documents;

use App\Core\Documents\Models\Document;
use App\Core\Documents\Models\DocumentVersion;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * The files of project documents. Those with personal data are stored encrypted.
 */
final class DocumentFiles
{
    public function __construct(private readonly PrivateFiles $files) {}

    /**
     * Store the file and run the database work in one transaction.
     *
     * @param  Closure(Closure(Document, int): DocumentVersion): Document  $work  receives a callback that attaches the file as a version
     */
    public function store(User $actor, UploadedFile $file, ?string $note, Closure $work): Document
    {
        return $this->files->keep($file, fn (StoredFile $stored): Document => $work(function (Document $document, int $version) use ($actor, $note, $stored): DocumentVersion {
            if ($document->confidentiality === DocumentConfidentiality::PersonalData) {
                $this->files->seal($stored->path);
            }

            return $document->versions()->create([
                'version' => $version,
                'path' => $stored->path,
                'original_name' => $stored->originalName,
                'mime_type' => $stored->type->mimeType(),
                'size' => $stored->size,
                'checksum' => $stored->checksum,
                'note' => $note,
                'uploaded_by' => $actor->id,
            ]);
        }));
    }

    /**
     * Encrypt what is stored already, for a document that turned out to hold personal data.
     */
    public function protect(Document $document): void
    {
        $document->versions()->pluck('path')->each(fn (string $path) => $this->files->seal($path));
    }

    public function response(DocumentVersion $version, bool $download): Response
    {
        return $this->files->response($version->path, $version->checksum, $version->fileType(), $this->downloadName($version), $download);
    }

    /**
     * "Kontrak induk v2.pdf" says more in a download folder than the name of the original file. A report
     * keeps its own name, which tells for whom it is.
     */
    private function downloadName(DocumentVersion $version): string
    {
        if ($version->document->status === DocumentStatus::Issued) {
            return $version->original_name;
        }

        $title = trim(preg_replace('/[^\pL\pN\-. ]+/u', ' ', $version->document->title) ?? '');

        return ($title === '' ? 'dokumen' : $title)." v{$version->version}.{$version->fileType()->value}";
    }
}
