<?php

namespace Tests\Feature\Integration;

use App\Core\Reporting\ReportCatalog;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use Tests\ReadsPdf;
use Tests\TestCase;

/**
 * Prints every report of a whole month and looks for what a client must never read. A report that is added
 * later is checked too.
 */
class ClientReportsTest extends TestCase
{
    use ReadsPdf, RunsProjectMonth;

    /** Wages, purchase prices, rates, taxes, costs, and what the company keeps. */
    private const AMOUNTS = [
        '66.000', '132.000', '3.960.000', '4.200.000', '16.500.000',
        '150.000', '230.000', '37.933,50', '75.867', '900.000', '1.265.000', '2.240.867', '200.000', '775.867', '2.040.867',
        '175.000', '350.000', '500.000', '555.000', '1.000.000', '1.110.000', '3.330.000', '4.235.000',
        '400.000', '2.000.000', '1.600.000', '3.600.000',
        '14.035.867', '14.167.867', '1.797.423,40',
    ];

    private const WORDS = ['Rahasia', 'Andi Wijaya', 'kasbon', 'margin', 'selisih', 'vendor', 'tarif', 'pemasok', 'keuntungan'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->runMonth();
    }

    /**
     * @return array<string, string> the text of every report in this version, by key
     */
    private function texts(ReportVersion $version): array
    {
        $owner = $this->staff['owner'];
        $texts = [];

        foreach (app(ReportCatalog::class)->for($owner, $this->project) as $key => $report) {
            if ($report->isAllowed($owner, $this->project, $version)) {
                $texts[$key] = $this->textOf(app(ReportPrinter::class)->print($owner, $report, $version, $this->project, $this->june()));
            }
        }

        return $texts;
    }

    /**
     * @return list<string>
     */
    private function secretsIn(string $text): array
    {
        return array_values(array_filter(
            [...self::AMOUNTS, ...self::WORDS],
            fn (string $secret): bool => preg_match('/(?<![\d.])'.preg_quote($secret, '/').'(?![\d]|[.,]\d)/iu', $text) === 1,
        ));
    }

    public function test_no_report_for_the_client_says_what_the_work_cost_the_company(): void
    {
        $texts = $this->texts(ReportVersion::External);

        $this->assertEqualsCanonicalizing(['rekap-biaya', 'buku-material', 'pemakaian-material', 'rekap-kehadiran', 'rekap-lembur', 'rekap-alat', 'rekap-angkutan'], array_keys($texts));
        $this->assertSame([], array_filter(array_map($this->secretsIn(...), $texts)));
        $this->assertStringContainsString('15.965.290,40', $texts['rekap-biaya']);
    }

    public function test_the_same_search_does_find_them_in_the_internal_reports(): void
    {
        $found = array_map($this->secretsIn(...), $this->texts(ReportVersion::Internal));

        $this->assertContains('14.035.867', $found['rekap-biaya']);
        $this->assertContains('3.960.000', $found['pemakaian-material']);
        $this->assertContains('Andi Wijaya', $found['rekap-kehadiran']);
        $this->assertContains('2.040.867', $found['rekap-upah']);
        $this->assertContains('4.235.000', $found['rekap-alat']);
        $this->assertContains('Rahasia', $found['rekap-angkutan']);
    }
}
