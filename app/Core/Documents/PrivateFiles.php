<?php

namespace App\Core\Documents;

use App\Core\Support\BusinessRuleViolation;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as BaseResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

/**
 * The private disk, which has no public address. Files with personal data are sealed: encrypted with
 * the key of the application, so that a copy of the disk alone reveals nothing.
 *
 * Use DocumentFiles for project documents and PersonalFiles for files about a person.
 */
final class PrivateFiles
{
    public const DISK = 'local';

    public const FOLDER = 'documents';

    private const DISK_IS_FULL = 'Berkas gagal disimpan di server. Ruang penyimpanan mungkin penuh. Hubungi administrator.';

    /** First line of a sealed file. Every next line is one encrypted part of the content. */
    private const SEAL = 'CONNEXIS-TERENKRIPSI-1';

    /** Files are sealed in parts, because the hosting gives a request little memory. */
    private const PART_BYTES = 1024 * 1024;

    public function __construct(private readonly StringEncrypter $encrypter) {}

    /**
     * Store the file, then run the database work in a transaction. The file is removed again when that
     * fails, or when a transaction around this one fails later.
     *
     * @template T
     *
     * @param  Closure(StoredFile): T  $work
     * @return T
     */
    public function keep(UploadedFile $file, Closure $work, string $subfolder = ''): mixed
    {
        $type = DocumentFileType::fromFile($file->getClientOriginalExtension(), $file->getMimeType())
            ?? throw new BusinessRuleViolation('Jenis berkas ini tidak bisa disimpan.');

        $folder = self::FOLDER.($subfolder === '' ? '' : "/{$subfolder}").'/'.now()->format('Y/m');
        $path = $this->write($file, $folder, Str::lower((string) Str::ulid()).'.'.$type->value);

        try {
            $result = DB::transaction(function () use ($file, $work, $type, $path): mixed {
                DB::afterRollBack(fn () => $this->delete($path));

                return $work(new StoredFile(
                    $path,
                    Str::limit(basename($file->getClientOriginalName()), 250, ''),
                    $type,
                    Storage::disk(self::DISK)->size($path),
                    (string) hash_file('sha256', $this->fullPath($path)),
                ));
            });
        } catch (Throwable $exception) {
            $this->delete($path);

            throw $exception;
        }

        // Livewire keeps its copy for a day, which is too long for identity cards.
        if ($file instanceof TemporaryUploadedFile) {
            DB::afterCommit(fn () => $this->deleteTemporary($file));
        }

        return $result;
    }

    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }

    /**
     * Encrypt a stored file in place. A file that is sealed already stays as it is.
     */
    public function seal(string $path): void
    {
        if ($this->isSealed($path)) {
            return;
        }

        $target = $this->fullPath($path);
        $draft = "{$target}.baru";
        $source = $this->open($target, 'rb');
        $sealed = $this->open($draft, 'wb');

        try {
            $this->append($sealed, self::SEAL."\n");

            while (($part = fread($source, self::PART_BYTES)) !== false && $part !== '') {
                $this->append($sealed, $this->encrypter->encryptString($part)."\n");
            }
        } catch (Throwable $exception) {
            fclose($sealed);
            unlink($draft);

            throw $exception;
        } finally {
            fclose($source);
        }

        fclose($sealed);
        rename($draft, $target);
    }

    public function isSealed(string $path): bool
    {
        if (! Storage::disk(self::DISK)->exists($path)) {
            return false;
        }

        $file = $this->open($this->fullPath($path), 'rb');
        $start = fread($file, strlen(self::SEAL));
        fclose($file);

        return $start === self::SEAL;
    }

    /**
     * Send a file. Storage::response() is not used because it needs fpassthru(), which the hosting blocks.
     *
     * @param  string  $checksum  of the readable content, so that a damaged file is never shown as a real one
     */
    public function response(string $path, string $checksum, DocumentFileType $type, string $name, bool $download): BaseResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($path), 404);

        $headers = [
            'Content-Type' => $type->mimeType(),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => $type->isImage() ? "default-src 'none'; sandbox" : "default-src 'none'; style-src 'unsafe-inline'; object-src 'self'",
            'Cache-Control' => 'private, no-store',
        ];

        $response = $this->isSealed($path)
            ? new Response($this->contents($path, $checksum), headers: $headers)
            : new BinaryFileResponse($this->fullPath($path), headers: $headers, public: false, autoLastModified: false);

        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $download || ! $type->opensInBrowser() ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            $name,
            str_replace('%', '', Str::ascii($name)),
        ));

        return $response;
    }

    /**
     * The readable content of a sealed file.
     */
    private function contents(string $path, string $checksum): string
    {
        $file = $this->open($this->fullPath($path), 'rb');
        $contents = '';

        try {
            fgets($file);

            while (($line = fgets($file)) !== false) {
                $contents .= $this->encrypter->decryptString(rtrim($line, "\n"));
            }
        } catch (DecryptException $exception) {
            throw new RuntimeException('A sealed file cannot be opened. APP_KEY differs from the key it was sealed with.', previous: $exception);
        } finally {
            fclose($file);
        }

        if (! hash_equals($checksum, hash('sha256', $contents))) {
            throw new RuntimeException('A sealed file is incomplete or damaged.');
        }

        return $contents;
    }

    /**
     * When the disk is full, the framework may leave the first part of a file and still answer that all
     * went well. Only a copy as large as the original counts.
     */
    private function write(UploadedFile $file, string $folder, string $name): string
    {
        $path = "{$folder}/{$name}";
        $original = filesize((string) $file->getRealPath());
        $isStored = $file->storeAs($folder, $name, self::DISK) !== false && Storage::disk(self::DISK)->exists($path);

        if (! $isStored || $original === false || Storage::disk(self::DISK)->size($path) !== $original) {
            $this->delete($path);

            throw new BusinessRuleViolation(self::DISK_IS_FULL);
        }

        return $path;
    }

    private function deleteTemporary(TemporaryUploadedFile $file): void
    {
        $path = FileUploadConfiguration::path($file->getFilename(), false);

        Storage::disk(FileUploadConfiguration::disk())->delete([$path, "{$path}.json"]);
    }

    private function fullPath(string $path): string
    {
        return Storage::disk(self::DISK)->path($path);
    }

    /**
     * @return resource
     */
    private function open(string $path, string $mode)
    {
        return fopen($path, $mode) ?: throw new RuntimeException('A file on the private disk cannot be opened.');
    }

    /**
     * @param  resource  $file
     */
    private function append($file, string $text): void
    {
        if (fwrite($file, $text) !== strlen($text)) {
            throw new BusinessRuleViolation(self::DISK_IS_FULL);
        }
    }
}
