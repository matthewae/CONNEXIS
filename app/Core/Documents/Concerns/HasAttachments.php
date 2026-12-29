<?php

namespace App\Core\Documents\Concerns;

use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @mixin Model
 */
trait HasAttachments
{
    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function hasAttachment(AttachmentKind $kind): bool
    {
        return $this->attachments()->where('kind', $kind)->exists();
    }
}
