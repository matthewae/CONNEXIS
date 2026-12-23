<?php

namespace App\Core\Documents\Models;

use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Links a document to the transaction it belongs to. The file, its versions, and its protection are
 * those of the document.
 *
 * @property int $id
 * @property int $document_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property AttachmentKind $kind
 * @property Carbon $created_at
 * @property-read Document $document
 * @property-read Model&Attachable $attachable
 */
#[Fillable(['document_id', 'kind'])]
class Attachment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => AttachmentKind::class];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
