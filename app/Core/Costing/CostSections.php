<?php

namespace App\Core\Costing;

use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Sorts costs or client prices by module, and names every row the way its module does.
 */
final class CostSections
{
    /** Columns that are added up when two rows turn out to be the same thing. */
    private const SUMS = ['quantity', 'total_cost', 'total_price', 'unpriced'];

    public function __construct(private readonly CostSources $sources) {}

    /**
     * What the client pays for comes first in every section.
     *
     * @param  Collection<int, covariant object>  $rows  of ProjectCosts::rows() or ClientCharges::rows()
     * @return array<string, Collection<int, array<string, mixed>>> per module, in the order of the menu
     */
    public function of(Collection $rows): array
    {
        $sections = $rows
            ->map(fn (object $row): array => $this->named((array) $row))
            ->groupBy('module')
            ->map(fn (Collection $section): Collection => $section
                ->groupBy(fn (array $row): string => implode('|', [$row['item_id'], $row['name'], $row['unit'], (int) $row['is_chargeable']]))
                ->map(fn (Collection $same): array => $this->merge($same))
                ->sortBy([['is_chargeable', 'desc'], ['name', 'asc'], ['unit', 'asc']])
                ->values());

        return $sections->sortKeysUsing(fn (string $one, string $other): int => $this->place($one) <=> $this->place($other))->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function named(array $row): array
    {
        return ['is_chargeable' => true, ...$row, ...$this->sources->labelOf($row['module'], $row['description'], $row['item_name'], $row['unit_symbol'])];
    }

    /**
     * An item that was renamed has rows under both names.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function merge(Collection $rows): array
    {
        $merged = $rows->firstOrFail();

        if ($rows->count() === 1) {
            return $merged;
        }

        foreach (array_intersect(self::SUMS, array_keys($merged)) as $column) {
            $known = $rows->whereNotNull($column);
            $merged[$column] = $known->isEmpty() ? null : (string) $known->reduce(fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus((string) $row[$column]), BigDecimal::zero());
        }

        return $merged;
    }

    private function place(string $module): int
    {
        $place = array_search($module, $this->sources->keys(), true);

        return $place === false ? PHP_INT_MAX : $place;
    }
}
