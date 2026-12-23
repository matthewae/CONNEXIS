<?php

namespace App\Core\Approval;

use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that is submitted for approval. Register the model in the morph map and its type in
 * ApprovalCatalog or in the module definition.
 *
 * @property-read Project $project
 *
 * @phpstan-require-extends Model
 */
interface Approvable
{
    /**
     * Key of the ApprovalType.
     */
    public function approvalType(): string;

    /**
     * @return BelongsTo<Project, covariant Model>
     */
    public function project(): BelongsTo;

    /**
     * What an approver recognizes, for example "Kontrak induk, versi 2".
     */
    public function approvalLabel(): string;

    /**
     * Path of the page on which the approver checks the content.
     */
    public function approvalUrl(): string;

    /**
     * Nobody approves what they may not read.
     */
    public function canBeOpenedBy(User $user): bool;

    /**
     * Permission needed to read about this in the history, or null when the whole project team may.
     */
    public function auditVisibleWith(): ?string;
}
