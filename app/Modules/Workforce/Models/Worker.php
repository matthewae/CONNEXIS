<?php

namespace App\Modules\Workforce\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Documents\Models\PersonalFile;
use App\Modules\Workforce\Database\Factories\WorkerFactory;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Someone who works on projects. Workers do not sign in, so they are not users.
 *
 * Wages, the identity, and the files have their own permissions. Ask WorkerAccess before loading them.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property WorkerClass $class
 * @property int $position_id
 * @property ?string $phone
 * @property ?string $notes
 * @property bool $is_active
 * @property ?int $created_by
 * @property-read Position $position
 * @property-read ?WorkerIdentity $identity
 * @property-read Collection<int, WorkerRate> $rates
 * @property-read Collection<int, ProjectWorker> $crews
 */
#[Fillable(['code', 'name', 'class', 'position_id', 'phone', 'notes', 'is_active', 'created_by'])]
#[UseFactory(WorkerFactory::class)]
class Worker extends Model
{
    /** @use HasFactory<WorkerFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'class' => WorkerClass::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return HasOne<WorkerIdentity, $this>
     */
    public function identity(): HasOne
    {
        return $this->hasOne(WorkerIdentity::class);
    }

    /**
     * @return HasMany<WorkerRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(WorkerRate::class);
    }

    /**
     * Every project on which this worker is or was employed.
     *
     * @return HasMany<ProjectWorker, $this>
     */
    public function crews(): HasMany
    {
        return $this->hasMany(ProjectWorker::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * @return HasMany<CashAdvance, $this>
     */
    public function cashAdvances(): HasMany
    {
        return $this->hasMany(CashAdvance::class);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return MorphMany<PersonalFile, $this>
     */
    public function files(): MorphMany
    {
        return $this->morphMany(PersonalFile::class, 'owner');
    }

    public function auditLabel(): string
    {
        return "{$this->name} ({$this->code})";
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['position_id' => [Position::class, 'name']];
    }
}
