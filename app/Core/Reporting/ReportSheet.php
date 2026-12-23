<?php

namespace App\Core\Reporting;

/**
 * The rows of a report for Excel. Numbers and dates stay numbers and dates, so that they can be added
 * up and sorted. Excel files are always internal, because anyone can change them after they are sent.
 */
final readonly class ReportSheet
{
    /**
     * @param  list<SheetColumn>  $columns
     * @param  iterable<array-key, object|array<string, mixed>>  $rows
     */
    public function __construct(
        public array $columns,
        public iterable $rows,
    ) {}
}
