<?php

namespace App\Core\Reporting;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * The part of a project that a report covers. A report always has a first and a last date.
 */
final readonly class ReportFilter
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $until,
        public ?int $categoryId = null,
        public string $search = '',
    ) {}

    /**
     * Read a filter from an address, or answer null when that holds something else than a period.
     *
     * @param  array<array-key, mixed>  $input
     */
    public static function fromQuery(array $input): ?self
    {
        $values = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $input);
        $from = self::date($values['dari'] ?? '');
        $until = self::date($values['sampai'] ?? '');

        if ($from === null || $until === null || $until->lessThan($from)) {
            return null;
        }

        return new self($from, $until, (int) ($values['kategori'] ?? '') ?: null, mb_substr($values['cari'] ?? '', 0, 100));
    }

    /**
     * The same filter as part of an address.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'dari' => $this->from->toDateString(),
            'sampai' => $this->until->toDateString(),
            'kategori' => (string) $this->categoryId,
            'cari' => $this->search,
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * "1 sampai 23 Desember 2026".
     */
    public function period(): string
    {
        $until = $this->until->translatedFormat('j F Y');

        return match (true) {
            $this->from->isSameDay($this->until) => $until,
            $this->from->isSameMonth($this->until) => "{$this->from->day} sampai {$until}",
            default => "{$this->from->translatedFormat('j F Y')} sampai {$until}",
        };
    }

    /**
     * Narrow a query to the period, and to the items when the report covers only a part of them.
     *
     * @template TQuery of Builder|EloquentBuilder<*>
     *
     * @param  TQuery  $query
     * @param  string  $table  table with the columns occurred_on and item_id
     * @return TQuery
     */
    public function narrow(Builder|EloquentBuilder $query, string $table): Builder|EloquentBuilder
    {
        $query->whereDate("{$table}.occurred_on", '>=', $this->from)->whereDate("{$table}.occurred_on", '<=', $this->until);

        if ($this->categoryId !== null || $this->words() !== []) {
            $query->whereIn("{$table}.item_id", fn (Builder $items) => $this->amongItems($items->from('items')->select('id')));
        }

        return $query;
    }

    /**
     * Keep only the items that the report covers.
     *
     * @template TQuery of Builder|EloquentBuilder<*>
     *
     * @param  TQuery  $items
     * @return TQuery
     */
    public function amongItems(Builder|EloquentBuilder $items): Builder|EloquentBuilder
    {
        if ($this->categoryId !== null) {
            $items->where('item_category_id', $this->categoryId);
        }

        return $this->matching($items);
    }

    /**
     * Keep only the rows whose name or code holds every word of the search.
     *
     * @template TQuery of Builder|EloquentBuilder<*>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function matching(Builder|EloquentBuilder $query, string $name = 'name', string $code = 'code'): Builder|EloquentBuilder
    {
        foreach ($this->words() as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder|EloquentBuilder $either) => $either->whereLike($name, $like)->orWhereLike($code, $like));
        }

        return $query;
    }

    private static function date(string $value): ?CarbonImmutable
    {
        return CarbonImmutable::hasFormatWithModifiers($value, 'Y-m-d') ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
    }

    /**
     * @return list<string>
     */
    private function words(): array
    {
        return array_values(array_filter(explode(' ', trim($this->search)), fn (string $word): bool => $word !== ''));
    }
}
