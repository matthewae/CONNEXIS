<?php

namespace App\Core\Reporting\Models;

use App\Core\Catalog\Models\ItemCategory;
use App\Core\Documents\Models\Document;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A PDF that was made for a client. The file never changes. A correction is a new PDF with its own
 * number that refers to this one.
 *
 * @property int $id
 * @property int $project_id
 * @property string $number
 * @property string $report key of the report
 * @property int $document_id
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property ?int $item_category_id
 * @property ?string $search
 * @property ?int $replaces_id
 * @property int $issued_by
 * @property CarbonImmutable $issued_at
 * @property-read Project $project
 * @property-read Document $document
 * @property-read ?ItemCategory $category
 * @property-read User $issuer
 * @property-read ?IssuedReport $replaces
 * @property-read ?IssuedReport $replacedBy
 */
#[Fillable(['project_id', 'number', 'report', 'document_id', 'period_start', 'period_end', 'item_category_id', 'search', 'replaces_id', 'issued_by', 'issued_at'])]
class IssuedReport extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'issued_at' => 'immutable_datetime',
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
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<ItemCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    /**
     * @return HasOne<self, $this>
     */
    public function replacedBy(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }

    public function filter(): ReportFilter
    {
        return new ReportFilter($this->period_start, $this->period_end, $this->item_category_id, (string) $this->search);
    }
}
