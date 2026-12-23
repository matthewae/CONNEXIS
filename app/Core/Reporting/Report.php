<?php

namespace App\Core\Reporting;

use App\Core\Access\AccessControl;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Models\User;

/**
 * A report of one project in two versions.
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
     * Zero when there is nothing to print.
     */
    abstract public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int;

    abstract public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent;

    abstract public function external(Project $project, ReportFilter $filter): ReportContent;

    abstract public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet;

    /**
     * The module whose costs need a client price before the external version can be printed.
     */
    public function pricedModule(): ?string
    {
        return null;
    }

    public function isAllowed(User $user, Project $project, ReportVersion $version): bool
    {
        $needed = $this->permissions($version);

        if ($version === ReportVersion::External) {
            $needed[] = self::CLIENT_PERMISSION;
        }

        return array_all($needed, fn (string $permission): bool => app(AccessControl::class)->allows($user, $permission, $project));
    }
}
