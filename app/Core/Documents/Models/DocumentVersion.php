<?php

namespace App\Core\Documents\Models;

use App\Core\Documents\DocumentFileType;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One uploaded file. Earlier versions are always kept.
 *
 * @property int $id
 * @property int $document_id
 * @property int $version
 * @property string $path place on the private disk, never shown to users
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $checksum SHA-256 of the content
 * @property ?string $note
 * @property int $uploaded_by
 * @property Carbon $created_at
 * @property ?Carbon $backed_up_at when the file was copied outside the hosting
 * @property-read Document $document
 * @property-read User $uploader
 */
#[Fillable(['version', 'path', 'original_name', 'mime_type', 'size', 'checksum', 'note', 'uploaded_by'])]
class DocumentVersion extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['backed_up_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function fileType(): DocumentFileType
    {
        return DocumentFileType::from(pathinfo($this->path, PATHINFO_EXTENSION));
    }
}
