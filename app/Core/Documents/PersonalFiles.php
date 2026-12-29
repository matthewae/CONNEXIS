<?php

namespace App\Core\Documents;

use App\Core\Audit\AuditTrail;
use App\Core\Documents\Models\PersonalFile;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files about a person. They are stored encrypted, and every time one is added, opened, or removed is
 * recorded. The caller checks permission.
 */
final class PersonalFiles
{
    private const SUBFOLDER = 'pribadi';

    public function __construct(
        private readonly PrivateFiles $files,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  string  $label  what the history calls the file, for example "KTP, Budi Santoso (PK-0001)"
     */
    public function add(User $actor, Model $owner, string $kind, string $label, UploadedFile $file, ?string $note = null): PersonalFile
    {
        return $this->files->keep($file, function (StoredFile $stored) use ($actor, $owner, $kind, $label, $note): PersonalFile {
            if (! $stored->type->opensInBrowser()) {
                throw new BusinessRuleViolation('Pakai foto atau PDF untuk berkas pribadi.');
            }

            $this->files->seal($stored->path);

            $saved = new PersonalFile([
                'kind' => $kind,
                'path' => $stored->path,
                'original_name' => $stored->originalName,
                'size' => $stored->size,
                'checksum' => $stored->checksum,
                'note' => $note,
                'uploaded_by' => $actor->id,
            ]);
            $saved->owner()->associate($owner)->save();
            $this->record('created', $saved, $label);

            return $saved;
        }, self::SUBFOLDER);
    }

    public function open(PersonalFile $file, string $label, bool $download): Response
    {
        $response = $this->files->response($file->path, $file->checksum, $file->fileType(), "{$label}.{$file->fileType()->value}", $download);
        $this->record('opened', $file, $label);

        return $response;
    }

    /**
     * Personal data that is wrong or no longer needed may not be kept, so the file itself disappears.
     */
    public function remove(PersonalFile $file, string $label, string $reason): void
    {
        DB::transaction(function () use ($file, $label, $reason): void {
            $file->delete();
            $this->record('deleted', $file, $label, $reason);
            DB::afterCommit(fn () => $this->files->delete($file->path));
        });
    }

    private function record(string $action, PersonalFile $file, string $label, ?string $note = null): void
    {
        $this->audit->record($action, 'personal_file', $file->id, $label, note: $note, visibleWith: 'personal-data.view');
    }
}
