<?php

namespace Tests\Feature\Integration;

use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Workforce\Actions\RequestCashAdvance;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\CashAdvanceData;
use Closure;
use Tests\TestCase;

/**
 * Cement was approved but not ordered yet when the project was finished.
 */
class FinishedProjectTest extends TestCase
{
    use RunsProjectMonth;

    private Requisition $waiting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runMonth();
        $this->waiting = $this->request([$this->cement->id => '40']);
        $this->project->update(['status' => ProjectStatus::Completed]);
    }

    /**
     * @return array<string, Closure(): mixed>
     */
    private function newWork(): array
    {
        return [
            'permintaan' => fn () => $this->request([$this->cement->id => '10']),
            'PO' => fn () => $this->order($this->waiting, [$this->cement->id => '66000']),
            'barang keluar' => fn () => $this->stock(StockDocumentType::Issue, '5', ['work_area' => 'Teras', 'received_by' => 'Mandor']),
            'absensi' => fn () => $this->attend(new AttendanceEntry(AttendanceStatus::Present, '07:00', '17:00')),
            'lembur' => $this->overtime(...),
            'kasbon' => fn () => app(RequestCashAdvance::class)->handle($this->staff['clerk'], $this->project, new CashAdvanceData($this->mason->id, '50000', 'Berobat', today())),
            'alat' => $this->useEquipment(...),
            'angkutan' => $this->moveSoil(...),
        ];
    }

    public function test_no_module_starts_new_work_in_a_finished_project(): void
    {
        $accepted = [];

        foreach ($this->newWork() as $name => $work) {
            try {
                $work();
                $accepted[] = $name;
            } catch (BusinessRuleViolation $exception) {
                $this->assertMatchesRegularExpression('/[Pp]royek.*(selesai|ditutup)/', $exception->getMessage(), $name);
            }
        }

        $this->assertSame([], $accepted);
    }

    public function test_no_page_offers_new_work_in_a_finished_project(): void
    {
        $this->actingAs($this->staff['buyer'])->get(route('procurement.orders.index', $this->project))->assertOk()->assertDontSee(['Buat PO', 'Catat beli tunai', 'Pilih barangnya']);
        $this->get(route('procurement.requisitions.show', [$this->project, $this->waiting]))->assertOk()->assertDontSee('Buat PO');

        foreach (['inventory.stock.index', 'inventory.documents.index'] as $page) {
            $this->actingAs($this->staff['keeper'])->get(route($page, $this->project))->assertOk()
                ->assertSee(['Pindah gudang', 'Cocokkan stok'])
                ->assertDontSeeHtml([route('inventory.documents.create', [$this->project, 'keluar']), route('inventory.documents.create', [$this->project, 'stok-awal'])]);
        }
    }

    public function test_what_is_left_can_still_be_settled(): void
    {
        $this->project->update(['status' => ProjectStatus::Active]);
        $ordered = $this->order($this->waiting, [$this->cement->id => '66000']);
        $this->project->update(['status' => ProjectStatus::Completed]);

        $this->receive($ordered);
        $this->assertSame(PurchaseOrderStatus::Received, $ordered->refresh()->status);

        $this->approve($this->stock(StockDocumentType::Adjustment, '37', ['reason' => 'Hitung akhir']), 'manager');
        $this->assertSame('37.0000', StockBalance::query()->sole()->quantity);

        foreach (['workforce.payroll.show' => $this->payroll, 'logistics.orders.show' => $this->transport] as $page => $record) {
            $this->actingAs($this->staff['finance'])->get(route($page, [$this->project, $record]))->assertOk();
        }

        $this->get(route('projects.reports.pdf', [$this->project, 'rekap-biaya', 'eksternal', ...$this->june()->toQuery()]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
