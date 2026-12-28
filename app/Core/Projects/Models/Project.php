<?php

namespace App\Core\Projects\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\ContractContext;
use App\Core\Projects\ProjectStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property ?int $project_folder_id
 * @property int $client_id
 * @property ContractContext $contract_context
 * @property ?string $contract_number
 * @property ?string $location
 * @property Carbon $starts_on
 * @property ?Carbon $ends_on
 * @property ProjectStatus $status
 * @property-read Client $client
 * @property-read ?ProjectFolder $folder
 */
#[Fillable(['code', 'name', 'project_folder_id', 'client_id', 'contract_context', 'contract_number', 'location', 'starts_on', 'ends_on', 'status'])]
#[UseFactory(ProjectFactory::class)]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_context' => ContractContext::class,
            'status' => ProjectStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::upper(trim($value)));
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * Addresses typed in lower case still find the project, whatever the database collation.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return parent::resolveRouteBinding($field === null || $field === 'code' ? Str::upper((string) $value) : $value, $field);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<ProjectFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProjectFolder::class, 'project_folder_id');
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', ProjectStatus::open());
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->whereAny(['code', 'name', 'location'], 'like', $pattern)
            ->orWhereHas('folder', fn (Builder $folder) => $folder->where('name', 'like', $pattern)));
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function auditProjectId(): int
    {
        return $this->id;
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['client_id' => [Client::class, 'name'], 'project_folder_id' => [ProjectFolder::class, 'name']];
    }
}
