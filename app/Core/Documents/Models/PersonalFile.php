<?php

namespace App\Core\Documents\Models;

use App\Core\Documents\DocumentFileType;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A file about a person, such as an identity card. It belongs to the person and not to a project, and it
 * is always stored encrypted. Use PersonalFiles to add, open, and remove it.
 *
 * @property int $id
 * @property string $owner_type
 * @property int $owner_id
 * @property string $kind defined by the module of the owner
 * @property string $path place on the private disk, never shown to users
 * @property string $original_name
 * @property int $size of the readable content
 * @property string $checksum SHA-256 of the readable content
 * @property ?string $note
 * @property int $uploaded_by
 * @property Carbon $created_at
 * @property ?Carbon $backed_up_at when the file was copied outside the hosting
 * @property-read User $uploader
 */
#[Fillable(['kind', 'path', 'original_name', 'size', 'checksum', 'note', 'uploaded_by'])]
class PersonalFile extends Model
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
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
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
