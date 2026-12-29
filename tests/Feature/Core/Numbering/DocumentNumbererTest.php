<?php

namespace Tests\Feature\Core\Numbering;

use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DocumentNumbererTest extends TestCase
{
    public function test_numbers_run_per_type_project_and_year(): void
    {
        $numberer = $this->app->make(DocumentNumberer::class);
        $shophouse = Project::factory()->create(['code' => 'RUKO-TS']);
        $school = Project::factory()->create(['code' => 'SDN-04']);
        $december = Carbon::parse('2026-12-31');

        $this->assertSame('001/PO/RUKO-TS/XII/2026', $numberer->next('PO', $shophouse, $december));
        $this->assertSame('002/PO/RUKO-TS/XII/2026', $numberer->next('PO', $shophouse, $december));
        $this->assertSame('001/BA/RUKO-TS/XII/2026', $numberer->next('BA', $shophouse, $december));
        $this->assertSame('001/PO/SDN-04/XII/2026', $numberer->next('PO', $school, $december));
        $this->assertSame('001/PO/RUKO-TS/I/2027', $numberer->next('PO', $shophouse, Carbon::parse('2027-01-01')));
    }

    public function test_a_failed_document_gives_its_number_back(): void
    {
        $numberer = $this->app->make(DocumentNumberer::class);
        $project = Project::factory()->create(['code' => 'RUKO-TS']);
        $date = Carbon::parse('2026-12-01');

        try {
            DB::transaction(function () use ($numberer, $project, $date): never {
                $numberer->next('PO', $project, $date);

                throw new RuntimeException('The document could not be stored.');
            });
        } catch (RuntimeException) {
            $this->assertSame('001/PO/RUKO-TS/XII/2026', $numberer->next('PO', $project, $date));
        }
    }

    public function test_the_company_chooses_the_format(): void
    {
        Setting::query()->create(['key' => 'numbering.format', 'value' => '{TAHUN}-{PROYEK}-{JENIS}-{URUT}', 'effective_from' => '2027-01-01']);
        $numberer = $this->app->make(DocumentNumberer::class);
        $project = Project::factory()->create(['code' => 'RUKO-TS']);

        $this->assertSame('001/PO/RUKO-TS/XII/2026', $numberer->next('PO', $project, Carbon::parse('2026-12-01')));
        $this->assertSame('2027-RUKO-TS-PO-001', $numberer->next('PO', $project, Carbon::parse('2027-01-02')));
    }

    public function test_company_codes_continue_without_a_year(): void
    {
        $numberer = $this->app->make(DocumentNumberer::class);

        $this->assertSame(['MAT-0001', 'MAT-0002', 'ALT-0001'], [$numberer->nextCode('MAT'), $numberer->nextCode('MAT'), $numberer->nextCode('ALT')]);
    }
}
