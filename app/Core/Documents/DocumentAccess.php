<?php

namespace App\Core\Documents;

use App\Core\Access\AccessControl;
use App\Core\Documents\Models\Document;
use App\Core\Documents\Models\DocumentVersion;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides who may open or change a document.
 *
 * Everyone may protect a document at any level, also when they cannot read that level themselves: a
 * warehouse officer uploads a receipt, a supervisor an identity card. They keep access to the files
 * they uploaded, not to versions that someone else adds.
 */
final class DocumentAccess
{
    public function __construct(private readonly AccessControl $access) {}

    public function canOpen(User $user, Document $document): bool
    {
        $project = $document->loadMissing('project')->project;

        return $this->access->allows($user, 'projects.view', $project)
            && $this->access->allows($user, 'documents.view', $project)
            && ($document->created_by === $user->id || $this->holdsLevel($user, $document));
    }

    public function canOpenFile(User $user, Document $document, DocumentVersion $version): bool
    {
        return $this->canOpen($user, $document)
            && ($version->uploaded_by === $user->id || $this->holdsLevel($user, $document));
    }

    public function holdsLevel(User $user, Document $document): bool
    {
        return in_array($document->confidentiality, $this->levels($user, $document->loadMissing('project')->project), true);
    }

    /**
     * Uploaders look after their own documents. Those who manage the project may change every document.
     */
    public function canChange(User $user, Document $document): bool
    {
        return $this->canOpen($user, $document)
            && $this->access->allows($user, 'documents.manage', $document->project)
            && ($document->created_by === $user->id || $this->access->allows($user, 'projects.manage', $document->project));
    }

    /**
     * An approved document is evidence, so only those who manage the project may void it. Attachments are
     * removed on the page of their transaction.
     */
    public function canVoid(User $user, Document $document): bool
    {
        return $this->canChange($user, $document)
            && $document->status->acceptsNewVersion()
            && $document->status !== DocumentStatus::Attached
            && ($document->status !== DocumentStatus::Approved || $this->access->allows($user, 'projects.manage', $document->project));
    }

    /**
     * Protection levels whose documents the user may open in this project.
     *
     * @return list<DocumentConfidentiality>
     */
    public function levels(User $user, Project $project): array
    {
        return array_values(array_filter(
            DocumentConfidentiality::cases(),
            fn (DocumentConfidentiality $level): bool => $level->permission() === null || $this->access->allows($user, $level->permission(), $project),
        ));
    }

    /**
     * @return Builder<Document>
     */
    public function visible(User $user, Project $project): Builder
    {
        $documents = Document::query()->whereBelongsTo($project);

        if (! $this->access->allows($user, 'documents.view', $project)) {
            return $documents->whereRaw('1 = 0');
        }

        return $documents->where(fn (Builder $query) => $query
            ->whereIn('confidentiality', $this->levels($user, $project))
            ->orWhere('created_by', $user->id));
    }
}
