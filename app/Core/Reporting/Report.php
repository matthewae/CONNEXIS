<?php

namespace App\Core\Reporting;

use App\Core\Access\AccessControl;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Models\User;

/**
 * A report of one project in two versions. See InternalReport for those that no client may have.
 *
 * The versions are built by separate methods, and those use separate query classes. The one for a client
 * never reads a cost, a wage, a cash advance, a vendor, or a margin, so none of these can end up in its
 * template by mistake.
 */
abstract class Report
{
    /** Permission for every external version, besides those of the report itself. */
    public const CLIENT_PERMISSION = 'client-reports.export';

    /**
     * Name in addresses and in the archive. It never changes.
     */
    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /**
     * What a version shows, in words for the person who has to choose.
     */
    abstract public function summary(ReportVersion $version): string;

    /**
     * @return list<string>
     */
    abstract protected function permissions(ReportVersion $version): array;

    /**
     * Who may open the external PDF files that were issued.
     */
    abstract public function confidentiality(): DocumentConfidentiality;

    /**
     * Rows in the PDF. Zero when there is nothing to print.
     */
    abstract public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int;

    abstract public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent;

    abstract public function external(Project $project, ReportFilter $filter): ReportContent;

    abstract public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet;

    /**
     * The versions in which this report exists.
     *
     * @return list<ReportVersion>
     */
    public function versions(): array
    {
        return ReportVersion::cases();
    }

    /**
     * Whether the report can be limited to one category of the catalog.
     */
    public function hasCategories(): bool
    {
        return true;
    }

    /**
     * Whether the report can be limited to a name or code.
     */
    public function hasSearch(): bool
    {
        return true;
    }

    /**
     * Rows in the Excel file, for reports that list more there than on paper.
     */
    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->countRows(ReportVersion::Internal, $project, $filter);
    }

    /**
     * Read a filter from an address, without the parts that this report does not know.
     *
     * @param  array<array-key, mixed>  $query
     */
    public function filter(array $query): ?ReportFilter
    {
        $filter = ReportFilter::fromQuery($query);

        return $filter === null ? null : new ReportFilter(
            $filter->from,
            $filter->until,
            $this->hasCategories() ? $filter->categoryId : null,
            $this->hasSearch() ? $filter->search : '',
        );
    }

    /**
     * Modules whose costs need a client price before the external version can be printed.
     *
     * @return list<string>
     */
    public function pricedModules(): array
    {
        return [];
    }

    /**
     * What is still missing from the records of the period, so that a client would receive an incomplete
     * report. Null when nothing is.
     */
    public function gap(Project $project, ReportFilter $filter): ?string
    {
        return null;
    }

    public function isAllowed(User $user, Project $project, ReportVersion $version): bool
    {
        if (! in_array($version, $this->versions(), true)) {
            return false;
        }

        $needed = $this->permissions($version);

        if ($version === ReportVersion::External) {
            $needed[] = self::CLIENT_PERMISSION;
        }

        return array_all($needed, fn (string $permission): bool => app(AccessControl::class)->allows($user, $permission, $project));
    }
}
