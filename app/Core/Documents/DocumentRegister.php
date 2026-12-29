<?php

namespace App\Core\Documents;

use App\Core\Documents\Models\Document;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Stores a new document with its first file and gives it a register number. The caller checks permission.
 */
final class DocumentRegister
{
    private const NUMBER_CODE = 'DOK';

    public function __construct(
        private readonly DocumentFiles $files,
        private readonly DocumentNumberer $numberer,
    ) {}

    /**
     * @param  array{title: string, category: DocumentCategory, confidentiality: DocumentConfidentiality, reference_number: ?string, document_date: ?string}  $data
     * @param  (Closure(Document): mixed)|null  $afterwards  work that must succeed or fail together with the document
     */
    public function add(User $author, Project $project, array $data, DocumentStatus $status, UploadedFile $file, ?Closure $afterwards = null): Document
    {
        return $this->files->store($author, $file, null, function (Closure $attach) use ($author, $project, $data, $status, $afterwards): Document {
            $document = Document::query()->create([
                ...$data,
                'project_id' => $project->id,
                'number' => $this->numberer->next(self::NUMBER_CODE, $project, today()),
                'status' => $status,
                'created_by' => $author->id,
            ]);
            $attach($document, 1);
            $afterwards?->__invoke($document);

            return $document;
        });
    }
}
