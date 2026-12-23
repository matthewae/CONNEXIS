<?php

namespace App\Core\Documents\Models;

use App\Core\Approval\Approvable;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Documents\DocumentAccess;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentStatus;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $number register number given by the application
 * @property string $title
 * @property DocumentCategory $category
 * @property DocumentConfidentiality $confidentiality
 * @property ?string $reference_number number printed on the document itself
 * @property ?Carbon $document_date
 * @property DocumentStatus $status
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read User $author
 * @property-read DocumentVersion $latestVersion
 * @property-read ?Attachment $attachment
 */
#[Fillable(['project_id', 'number', 'title', 'category', 'confidentiality', 'reference_number', 'document_date', 'status', 'created_by'])]
#[UseFactory(DocumentFactory::class)]
class Document extends Model implements Approvable
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'confidentiality' => DocumentConfidentiality::class,
            'document_date' => 'date',
            'status' => DocumentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<DocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    /**
     * @return HasOne<DocumentVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->ofMany('version', 'max');
    }

    /**
     * @return MorphMany<ApprovalRequest, $this>
     */
    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }

    /**
     * The transaction this document belongs to, if any.
     *
     * @return HasOne<Attachment, $this>
     */
    public function attachment(): HasOne
    {
        return $this->hasOne(Attachment::class);
    }

    public function approvalType(): string
    {
        return 'project-document';
    }

    public function approvalLabel(): string
    {
        return "{$this->title}, versi {$this->versions()->max('version')}";
    }

    public function approvalUrl(): string
    {
        return route('projects.documents.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return app(DocumentAccess::class)->canOpen($user, $this);
    }

    public function auditLabel(): string
    {
        return "{$this->title} ({$this->number})";
    }

    public function auditProjectId(): int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): ?string
    {
        return $this->confidentiality->permission();
    }

    /**
     * Status changes are recorded as submissions and decisions.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'status'];
    }
}
