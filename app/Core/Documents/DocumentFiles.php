<?php

namespace App\Core\Documents;

use App\Core\Documents\Models\Document;
use App\Core\Documents\Models\DocumentVersion;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

/**
 * Keeps document files on the private disk, which has no public address.
 */
final class DocumentFiles
{
    public const DISK = 'local';

    public const FOLDER = 'documents';

    /**
     * Store the file, then run the database work in a transaction. The file is removed again when that
     * fails, or when a transaction around this one fails later.
     *
     * @param  Closure(Closure(Document, int): DocumentVersion): Document  $work  receives a callback that attaches the file as a version
     */
    public function store(User $actor, UploadedFile $file, ?string $note, Closure $work): Document
    {
        $type = DocumentFileType::fromFile($file->getClientOriginalExtension(), $file->getMimeType())
            ?? throw new BusinessRuleViolation('Jenis berkas ini tidak bisa disimpan.');

        $path = $file->storeAs(self::FOLDER.'/'.now()->format('Y/m'), Str::lower((string) Str::ulid()).'.'.$type->value, self::DISK);

        if ($path === false) {
            throw new BusinessRuleViolation('Berkas gagal disimpan di server. Ruang penyimpanan mungkin penuh. Hubungi administrator.');
        }

        try {
            $document = DB::transaction(function () use ($actor, $file, $note, $work, $type, $path): Document {
                DB::afterRollBack(fn () => Storage::disk(self::DISK)->delete($path));

                return $work(fn (Document $document, int $version): DocumentVersion => $document->versions()->create([
                    'version' => $version,
                    'path' => $path,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
                    'mime_type' => $type->mimeType(),
                    'size' => Storage::disk(self::DISK)->size($path),
                    'checksum' => hash_file('sha256', Storage::disk(self::DISK)->path($path)),
                    'note' => $note,
                    'uploaded_by' => $actor->id,
                ]));
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }

        // Livewire keeps its copy for a day, which is too long for identity cards.
        if ($file instanceof TemporaryUploadedFile) {
            DB::afterCommit(fn () => $this->deleteTemporary($file));
        }

        return $document;
    }

    private function deleteTemporary(TemporaryUploadedFile $file): void
    {
        $path = FileUploadConfiguration::path($file->getFilename(), false);

        Storage::disk(FileUploadConfiguration::disk())->delete([$path, "{$path}.json"]);
    }

    /**
     * Storage::response() is not used because it needs fpassthru(), which the hosting blocks.
     */
    public function response(DocumentVersion $version, bool $download): BinaryFileResponse
    {
        $type = $version->fileType();
        $disk = Storage::disk(self::DISK);

        abort_unless($disk->exists($version->path), 404);

        $response = new BinaryFileResponse($disk->path($version->path), headers: [
            'Content-Type' => $type->mimeType(),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $type->isImage() ? "default-src 'none'; sandbox" : "default-src 'none'; style-src 'unsafe-inline'; object-src 'self'",
            'Cache-Control' => 'private, no-store',
        ], public: false, autoLastModified: false);

        $name = $this->downloadName($version);

        return $response->setContentDisposition(
            $download || ! $type->opensInBrowser() ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            $name,
            str_replace('%', '', Str::ascii($name)),
        );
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
