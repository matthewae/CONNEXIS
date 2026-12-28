<?php

namespace App\Core\Reporting;

use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use LogicException;

/**
 * A report that stays in the company, such as wages and cash advances. It has no version for clients
 * that somebody could choose by mistake.
 */
abstract class InternalReport extends Report
{
    final public function versions(): array
    {
        return [ReportVersion::Internal];
    }

    final public function confidentiality(): DocumentConfidentiality
    {
        throw $this->neverIssued();
    }

    final public function external(Project $project, ReportFilter $filter): ReportContent
    {
        throw $this->neverIssued();
    }

    private function neverIssued(): LogicException
    {
        return new LogicException("{$this->title()} has no version for clients.");
    }
}
