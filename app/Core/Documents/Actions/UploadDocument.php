<?php

namespace App\Core\Documents\Actions;

use App\Core\Access\AccessControl;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFiles;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Models\Document;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;

final class UploadDocument
{
    private const NUMBER_CODE = 'DOK';

    public function __construct(
        private readonly AccessControl $access,
        private readonly DocumentFiles $files,
        private readonly DocumentNumberer $numberer,
    ) {}

    /**
     * @param  array{title: string, category: DocumentCategory, confidentiality: DocumentConfidentiality, reference_number: ?string, document_date: ?string}  $data
     */
    public function handle(User $actor, Project $project, array $data, UploadedFile $file): Document
    {
        if (! $this->access->allows($actor, 'documents.manage', $project)) {
            throw new AuthorizationException;
        }

        if (! $data['category']->allows($data['confidentiality'])) {
            throw new BusinessRuleViolation('KTP dan data pekerja selalu disimpan sebagai data pribadi.');
        }

        return $this->files->store($actor, $file, null, function (Closure $attach) use ($actor, $project, $data): Document {
            $document = Document::query()->create([
                ...$data,
                'project_id' => $project->id,
                'number' => $this->numberer->next(self::NUMBER_CODE, $project, today()),
                'status' => DocumentStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $attach($document, 1);

            return $document;
        });
    }
}
