<?php

namespace App\Core\Reporting\Actions;

use App\Core\Audit\AuditTrail;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentRegister;
use App\Core\Documents\DocumentStatus;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Models\IssuedReport;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Makes the external PDF final: it gets a number, and exactly this file is kept.
 */
final class IssueReport
{
    private const NUMBER_CODE = 'LAP';

    public function __construct(
        private readonly DocumentNumberer $numberer,
        private readonly ReportPrinter $printer,
        private readonly DocumentRegister $documents,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(User $actor, Report $report, Project $project, ReportFilter $filter, ?IssuedReport $replaces = null): IssuedReport
    {
        if (! $report->isAllowed($actor, $project, ReportVersion::External)) {
            throw new AuthorizationException;
        }

        // Before a number is taken, so that a refused report does not keep others waiting.
        $this->printer->ensurePossible($report, ReportVersion::External, $project, $filter);
        $path = storage_path('framework/cache/pdf/'.Str::lower((string) Str::ulid()).'.pdf');

        try {
            return DB::transaction(function () use ($actor, $report, $project, $filter, $replaces, $path): IssuedReport {
                $this->ensureReplaceable($replaces, $report, $project);

                $number = $this->numberer->next(self::NUMBER_CODE, $project, today());
                File::ensureDirectoryExists(dirname($path));
                File::put($path, $this->printer->print($actor, $report, ReportVersion::External, $project, $filter, $number, $replaces?->number));

                $document = $this->documents->add($actor, $project, [
                    'title' => "{$report->title()}, {$filter->period()}",
                    'category' => DocumentCategory::Report,
                    'confidentiality' => $report->confidentiality(),
                    'reference_number' => $number,
                    'document_date' => today()->toDateString(),
                ], DocumentStatus::Issued, new UploadedFile($path, $this->printer->issuedFileName($report, $number), 'application/pdf', test: true));

                $issued = IssuedReport::query()->create([
                    'project_id' => $project->id,
                    'number' => $number,
                    'report' => $report->key(),
                    'document_id' => $document->id,
                    'period_start' => $filter->from,
                    'period_end' => $filter->until,
                    'item_category_id' => $filter->categoryId,
                    'search' => $filter->search === '' ? null : $filter->search,
                    'replaces_id' => $replaces?->id,
                    'issued_by' => $actor->id,
                    'issued_at' => now(),
                ]);

                $this->audit->record('issued', 'issued_report', $issued->id, "{$report->title()} {$number}", after: array_filter([
                    'period' => $filter->period(),
                    'replaces_id' => $replaces?->number,
                ]), projectId: $project->id, visibleWith: $report->confidentiality()->permission());

                return $issued;
            }, attempts: 3);
        } finally {
            File::delete($path);
        }
    }

    private function ensureReplaceable(?IssuedReport $replaces, Report $report, Project $project): void
    {
        if ($replaces === null) {
            return;
        }

        IssuedReport::query()->whereKey($replaces->id)->lockForUpdate()->firstOrFail();

        if ($replaces->project_id !== $project->id || $replaces->report !== $report->key()) {
            throw new BusinessRuleViolation('Revisi harus untuk laporan dan proyek yang sama.');
        }

        if ($replaces->replacedBy()->exists()) {
            throw new BusinessRuleViolation("{$replaces->number} sudah direvisi. Buat revisi dari PDF yang terbaru.");
        }
    }
}
