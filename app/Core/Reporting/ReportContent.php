<?php

namespace App\Core\Reporting;

/**
 * The template of one version of a report with everything it prints.
 */
final readonly class ReportContent
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $view,
        public array $data,
        public bool $isLandscape = false,
    ) {}
}
