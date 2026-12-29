<?php

namespace App\Core\Documents;

use App\Core\Documents\Models\Attachment;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A transaction that keeps files such as receipts and delivery notes. Register the model in the morph
 * map of its module and use the HasAttachments trait.
 *
 * @property-read Project $project
 *
 * @phpstan-require-extends Model
 */
interface Attachable
{
    /**
     * @return BelongsTo<Project, covariant Model>
     */
    public function project(): BelongsTo;

    /**
     * @return MorphMany<Attachment, covariant Model>
     */
    public function attachments(): MorphMany;

    /**
     * Kinds that make sense for this transaction, in the order in which they are offered.
     *
     * @return non-empty-list<AttachmentKind>
     */
    public function attachmentKinds(): array;

    /**
     * How the title of the document refers to the transaction, for example "PO 001/PO/RUKO-TS/XII/2026".
     */
    public function attachmentLabel(): string;

    /**
     * Path of the page of the transaction.
     */
    public function attachmentUrl(): string;

    public function canBeOpenedBy(User $user): bool;

    public function acceptsAttachmentsFrom(User $user): bool;

    /**
     * Files of a finished transaction are evidence. They may be added and replaced, never removed.
     */
    public function keepsAttachments(): bool;
}
