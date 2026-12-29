<?php

namespace App\Core\Audit\Concerns;

use App\Core\Audit\AuditTrail;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Records every creation, change, and deletion of the model in the audit history.
 *
 * Hidden attributes are never recorded. Bulk updates through a query skip model events, so change
 * audited models one by one.
 *
 * @mixin Model
 */
trait RecordsChanges
{
    /**
     * The name a reader recognizes, for example a project name or a document number.
     */
    abstract public function auditLabel(): string;

    public static function bootRecordsChanges(): void
    {
        static::created(fn (self $model) => $model->recordChange('created', [], $model->auditedAttributes(array_keys($model->getAttributes()))));
        static::updated(function (self $model): void {
            $keys = array_keys($model->getChanges());
            $model->recordChange('updated', $model->auditedAttributes($keys, original: true), $model->auditedAttributes($keys));
        });
        static::deleted(fn (self $model) => $model->recordChange('deleted', $model->auditedAttributes(array_keys($model->getAttributes())), []));
    }

    public function auditType(): string
    {
        return Str::snake(class_basename($this));
    }

    public function auditProjectId(): ?int
    {
        return null;
    }

    /**
     * Permission needed to read these entries besides access to the history, for example for prices.
     */
    public function auditVisibleWith(): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  ?string  $visibleWith  permission needed to read this entry, when it is not the usual one
     */
    public function recordAudit(string $action, array $before = [], array $after = [], ?string $note = null, ?string $visibleWith = null): void
    {
        app(AuditTrail::class)->record(
            $action,
            $this->auditType(),
            $this->getKey(),
            $this->auditLabel(),
            $before,
            $after,
            $this->auditProjectId(),
            $note,
            $visibleWith ?? $this->auditVisibleWith(),
        );
    }

    /**
     * Foreign keys to store as readable text, because an identifier says nothing to a reader.
     *
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function recordChange(string $action, array $before, array $after): void
    {
        if ($action === 'updated' && $after === []) {
            return;
        }

        $this->recordAudit($action, $before, $after);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function auditedAttributes(array $keys, bool $original = false): array
    {
        $ignored = [$this->getKeyName(), 'created_at', 'updated_at', 'created_by', ...$this->getHidden(), ...$this->auditIgnores()];
        $values = [];

        foreach (array_diff($keys, $ignored) as $key) {
            $value = $this->auditValue($key, $original ? $this->getOriginal($key) : $this->getAttribute($key));

            if ($value !== null || $this->wasChanged($key)) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    private function auditValue(string $key, mixed $value): mixed
    {
        if ($value !== null && isset($this->auditReferences()[$key])) {
            [$class, $label] = $this->auditReferences()[$key];

            return $class::query()->whereKey($value)->value($label) ?? $value;
        }

        return match (true) {
            $value instanceof BackedEnum => method_exists($value, 'label') ? $value->label() : $value->value,
            $value instanceof DateTimeInterface => $value->format($this->hasCast($key, ['date', 'immutable_date']) ? 'Y-m-d' : 'Y-m-d H:i'),
            default => $value,
        };
    }
}
