<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Projects\Models\Project;
use App\Modules\Workforce\Actions\ChangeOvertime;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\ReadsPdf;
use Tests\TestCase;

/**
 * Payslips, receipts, and overtime orders on paper.
 */
class PrintTest extends TestCase
{
    use PaysWages, ReadsPdf;

    private Worker $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
        $this->budi = $this->mason();
    }

    private function open(string $route, Model|int ...$parameters): TestResponse
    {
        return $this->get(route("workforce.{$route}", [$this->project, ...$parameters]));
    }

    private function read(string $route, Model|int ...$parameters): string
    {
        return $this->textOf((string) $this->open($route, ...$parameters)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
    }

    /**
     * One week with everything that a payslip can hold.
     */
    private function fullWeek(): PayrollPeriod
    {
        $this->christmas();
        $this->attendWeek($this->budi);
        $this->overtime($this->budi, '2026-12-22', 90);
        $this->advance($this->budi, '600000');
        $period = $this->period();
        app(ChangePayroll::class)->adjust($this->clerk, $period, $this->budi->id, AdjustmentKind::Addition, '50000', 'Uang makan');
        app(ChangePayroll::class)->adjust($this->clerk, $period, $this->budi->id, AdjustmentKind::Deduction, '20000', 'Ganti sarung tangan');

        return $period;
    }

    public function test_a_payslip_shows_how_the_amount_came_about(): void
    {
        $period = $this->approved($this->fullWeek());
        $payslip = Payslip::query()->sole();

        $text = $this->actingAs($this->clerk)->read('payroll.payslip.pdf', $period, $this->budi);

        foreach ([
            'Slip upah', '20 sampai 26 Des 2026', $period->number, 'Budi', $this->budi->code, 'Sen 21 Des', 'Sel 22 Des (1 jam 30 menit)',
            '5 hari x Rp150.000', 'Rp750.000', 'Uang makan', 'Rp50.000', 'Ganti sarung tangan', '-Rp20.000',
            'Sisa Rp600.000 menjadi', 'Diterima Rp'.number_format((float) $payslip->net_pay, 0, ',', '.'), 'Terbilang', 'rupiah',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_nothing_is_printed_before_the_wages_are_approved(): void
    {
        $this->actingAs($this->clerk);
        $period = $this->fullWeek();
        $pages = fn (): array => array_map(fn (array $page): int => $this->open(...$page)->getStatusCode(), [
            ['payroll.payslip.pdf', $period, $this->budi], ['payroll.payslips.pdf', $period], ['payroll.receipt', $period],
        ]);

        $this->assertSame([404, 404, 404], $pages());
        $this->open('payroll.show', $period)->assertDontSee('Cetak');

        $this->submitted($period);
        $this->assertSame([404, 404, 404], $pages());

        $this->approve($period, $this->manager, $this->finance);
        $this->assertSame([200, 200, 200], $pages());
        $this->open('payroll.show', $period)->assertSee('Cetak semua slip')->assertSee('Cetak tanda terima');
        $this->open('payroll.payslip', $period, $this->budi)->assertSee('Cetak slip');
    }

    public function test_the_receipt_lists_everybody_with_a_place_to_sign(): void
    {
        $this->attendWeek($this->budi);
        $this->attendWeek($this->mason('Cici', '120000'));
        $period = $this->approved($this->period());
        $slip = Payslip::query()->whereBelongsTo($this->budi)->sole();
        app(PayPayslips::class)->handle($this->clerk, $period, [$slip->id], Carbon::parse('2026-12-26'));

        $response = $this->actingAs($this->finance)->open('payroll.receipt', $period);
        $text = $this->textOf((string) $response->assertOk()->getContent());

        foreach (['Internal, tidak untuk diedarkan', 'Tanda terima upah', 'Tanda tangan', 'Dibayar 26 Des 2026', 'Cici', 'Jumlah 12 Rp1.620.000', 'satu juta enam ratus dua puluh ribu rupiah', 'Dibuat oleh Hana', "Disetujui oleh {$this->manager->name}", "Disetujui oleh {$this->finance->name}"] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        $this->assertStringStartsWith('inline; filename="INTERNAL_tanda-terima-upah_', (string) $response->headers->get('Content-Disposition'));
        $this->assertLacks(['Slip upah'], $text);

        $slips = $this->read('payroll.payslips.pdf', $period);
        $this->assertSame(2, substr_count($slips, 'Terbilang'));
        $this->assertSame(1, substr_count($this->read('payroll.payslip.pdf', $period, $this->budi), 'Terbilang'));
    }

    public function test_a_worker_without_a_payslip_and_another_project_give_nothing(): void
    {
        $this->attendWeek($this->budi);
        $period = $this->approved($this->period());
        [$other, , $manager] = $this->team();
        $this->actingAs($this->clerk);

        $this->open('payroll.payslip.pdf', $period, $this->mason('Cici'))->assertNotFound();
        $this->get(route('workforce.payroll.receipt', [$other, $period]))->assertNotFound();
        $this->get(route('workforce.payroll.payslips.pdf', [$other, $period]))->assertNotFound();
        $this->actingAs($manager)->open('payroll.receipt', $period)->assertNotFound();
    }

    public function test_only_roles_that_export_wages_print_payslips_and_receipts(): void
    {
        $this->attendWeek($this->budi);
        $advance = $this->advance($this->budi, '100000');
        $period = $this->approved($this->period());

        foreach ([[$this->clerk, 200], [$this->manager, 200], [$this->finance, 200], [$this->supervisor, 403], [$this->memberOf($this->project, DefaultRole::WarehouseOfficer), 403]] as [$reader, $status]) {
            $this->actingAs($reader);
            $this->open('payroll.payslip.pdf', $period, $this->budi)->assertStatus($status);
            $this->open('payroll.payslips.pdf', $period)->assertStatus($status);
            $this->open('payroll.receipt', $period)->assertStatus($status);
            $this->open('cash-advances.pdf', $advance)->assertStatus($status);
        }

        $this->actingAs($this->supervisor)->open('payroll.show', $period)->assertOk()->assertDontSee('Cetak');
        $this->open('cash-advances.show', $advance)->assertOk()->assertDontSee('Cetak');
    }

    public function test_the_receipt_of_a_cash_advance_exists_from_its_approval_on(): void
    {
        $advance = $this->requested($this->budi, '1250000', '2026-12-23');
        $this->actingAs($this->clerk);
        $this->open('cash-advances.pdf', $advance)->assertNotFound();
        $this->open('cash-advances.show', $advance)->assertDontSee('Cetak tanda terima');

        $this->approve($advance, $this->manager);
        $text = $this->read('cash-advances.pdf', $advance);

        foreach (['Tanda terima kasbon', $advance->refresh()->number, 'Budi', 'Biaya sekolah', 'Rabu, 23 Desember 2026', 'Rp1.250.000', 'Satu juta dua ratus lima puluh ribu rupiah', 'paling banyak 30%', "Disetujui oleh {$this->manager->name}"] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        $this->open('cash-advances.show', $advance)->assertSee('Cetak tanda terima');
        [$other] = $this->team();
        $this->get(route('workforce.cash-advances.pdf', [$other, $advance]))->assertNotFound();
    }

    public function test_a_supervisor_prints_the_overtime_order_to_collect_signatures(): void
    {
        $this->attend($this->budi, '2026-12-26');
        $absent = $this->mason('Cici');
        $this->attend($absent, '2026-12-26');
        $overtime = $this->overtime($this->budi, '2026-12-26', 90)->assignment;
        $overtime->candidates()->create(['worker_id' => $absent->id, 'worker_class' => $absent->class, 'starts_at' => '16:00', 'recent_count' => 0, 'status' => 'accepted', 'minutes' => 0]);

        $overtime->update(['status' => OvertimeStatus::Draft]);
        $this->actingAs($this->supervisor);
        $this->open('overtime.pdf', $overtime)->assertNotFound();
        $this->open('overtime.show', $overtime)->assertDontSee('Cetak surat lembur');
        app(ChangeOvertime::class)->submit($this->supervisor, $overtime);
        $this->open('overtime.pdf', $overtime)->assertNotFound();
        $this->approve($overtime, $this->manager);

        $text = $this->read('overtime.pdf', $overtime);
        foreach (['Surat perintah kerja lembur', $overtime->number, 'Sabtu, 26 Desember 2026', 'Cor kolom', 'Budi', 'Cici', '16.00', '3 jam', 'Tanda tangan', "Disetujui oleh {$this->manager->name}"] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertLacks(['Dikerjakan'], $text);
        $this->assertLacksAmounts($text);

        $overtime->update(['status' => OvertimeStatus::Completed]);
        $text = $this->read('overtime.pdf', $overtime);
        $this->assertStringContainsString('Dikerjakan', $text);
        $this->assertStringContainsString('17.30 1 jam 30 menit', $text);
        $this->assertStringContainsString('Tidak jadi', $text);
        $this->open('overtime.show', $overtime)->assertSee('Cetak surat lembur');
    }

    public function test_who_may_print_an_overtime_order(): void
    {
        $overtime = $this->overtime($this->budi, '2026-12-22', 60)->assignment;

        foreach ([[$this->clerk, 200], [$this->finance, 200], [$this->supervisor, 200], [$this->memberOf($this->project, DefaultRole::WarehouseOfficer), 403], [$this->memberOf(Project::factory()->withModules()->create(), DefaultRole::SiteSupervisor), 404]] as [$reader, $status]) {
            $this->actingAs($reader)->open('overtime.pdf', $overtime)->assertStatus($status);
        }
    }
}
