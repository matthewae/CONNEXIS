<?php

namespace Tests\Feature\Integration;

use App\Core\Access\DefaultRole;
use App\Core\Documents\Actions\ManageAttachments;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Models\Document;
use App\Core\Projects\Models\Project;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\OvertimeAssignment;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Who may open what, in a project in which every module has work: the table in docs/04-modul-dan-izin.md.
 */
class AccessAcrossModulesTest extends TestCase
{
    use RunsProjectMonth;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runMonth();
    }

    /**
     * @return array<string, array{DefaultRole, list<string>}> the pages of the project that stay closed for a role
     */
    public static function closedPages(): array
    {
        $crew = ['workforce.crew.index', 'workforce.attendance.index', 'workforce.overtime.index', 'workforce.cash-advances.index', 'workforce.payroll.index'];
        $orders = ['procurement.orders.index'];
        $goods = ['procurement.requisitions.index', ...$orders, 'inventory.stock.index', 'inventory.documents.index', 'material.ledger'];

        return [
            'super administrator' => [DefaultRole::SuperAdministrator, []],
            'company administrator' => [DefaultRole::CompanyAdministrator, []],
            'project manager' => [DefaultRole::ProjectManager, []],
            'finance officer' => [DefaultRole::FinanceOfficer, []],
            'site supervisor' => [DefaultRole::SiteSupervisor, [...$orders, 'equipment.rentals.index', 'projects.reports.index']],
            'procurement officer' => [DefaultRole::ProcurementOfficer, [...$crew, 'projects.reports.index']],
            'warehouse officer' => [DefaultRole::WarehouseOfficer, [...$crew, 'equipment.rentals.index']],
            'workforce administrator' => [DefaultRole::WorkforceAdministrator, [...$goods, 'equipment.site.index', 'equipment.movements.index', 'equipment.rentals.index', 'logistics.orders.index']],
            'equipment officer' => [DefaultRole::EquipmentOfficer, $crew],
            'logistics officer' => [DefaultRole::LogisticsOfficer, [...$crew, ...$orders, 'equipment.rentals.index']],
        ];
    }

    /**
     * @param  list<string>  $closed
     */
    #[DataProvider('closedPages')]
    public function test_a_role_opens_exactly_the_pages_that_belong_to_it(DefaultRole $role, array $closed): void
    {
        $user = $role->isCompanyOnly() ? $this->userWithRole($role) : $this->memberOf($this->project, $role);
        $pages = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => $route->parameterNames() === ['project'] && str_ends_with((string) $route->getName(), 'index') || $route->getName() === 'material.ledger')
            ->map(fn (Route $route): string => (string) $route->getName());
        $this->assertGreaterThanOrEqual(16, $pages->count());

        $this->assertEqualsCanonicalizing($closed, $pages->filter(fn (string $page): bool => ! $this->actingAs($user)->get(route($page, $this->project))->isOk())->values()->all());
    }

    public function test_a_transaction_only_opens_in_its_own_project(): void
    {
        $other = Project::factory()->withModules()->create();
        $records = [
            'procurement.requisitions.show' => $this->requisition,
            'procurement.orders.show' => PurchaseOrder::query()->firstOrFail(),
            'procurement.orders.pdf' => PurchaseOrder::query()->firstOrFail(),
            'procurement.receipts.show' => GoodsReceipt::query()->firstOrFail(),
            'inventory.documents.show' => StockDocument::query()->firstOrFail(),
            'workforce.overtime.show' => OvertimeAssignment::query()->sole(),
            'workforce.overtime.pdf' => OvertimeAssignment::query()->sole(),
            'workforce.cash-advances.show' => CashAdvance::query()->sole(),
            'workforce.cash-advances.pdf' => CashAdvance::query()->sole(),
            'workforce.payroll.show' => $this->payroll,
            'workforce.payroll.receipt' => $this->payroll,
            'workforce.payroll.payslips.pdf' => $this->payroll,
            'equipment.movements.show' => EquipmentMovement::query()->where('project_id', $this->project->id)->firstOrFail(),
            'equipment.rentals.show' => EquipmentRental::query()->sole(),
            'equipment.rentals.pdf' => EquipmentRental::query()->sole(),
            'logistics.orders.show' => $this->transport,
            'logistics.orders.pdf' => $this->transport,
            'projects.documents.show' => Document::query()->firstOrFail(),
        ];
        $this->actingAs($this->staff['owner']);

        foreach ($records as $page => $record) {
            $this->assertSame([$page, 200, 404], [$page, $this->get(route($page, [$this->project, $record]))->status(), $this->get(route($page, [$other, $record]))->status()]);
        }
    }

    /**
     * The same kinds of files are attached in different modules, and the same people may open them there.
     */
    public function test_attachments_of_every_module_open_only_for_those_who_may_read_them(): void
    {
        $owner = $this->staff['owner'];
        $attach = fn ($subject, AttachmentKind $kind): Document => app(ManageAttachments::class)->add($owner, $subject, $kind, UploadedFile::fake()->createWithContent('berkas.pdf', "%PDF-1.4\n%%EOF"));
        $everyone = ['supervisor', 'manager', 'buyer', 'finance', 'keeper', 'clerk', 'mechanic', 'dispatcher', 'owner'];
        $seesPrices = ['manager', 'buyer', 'finance', 'owner'];
        $files = [
            'Surat jalan penerimaan' => [$attach(GoodsReceipt::query()->firstOrFail(), AttachmentKind::DeliveryNote), $everyone],
            'Bon penerimaan' => [$attach(GoodsReceipt::query()->firstOrFail(), AttachmentKind::Receipt), $seesPrices],
            'Faktur PO' => [$attach(PurchaseOrder::query()->firstOrFail(), AttachmentKind::TaxInvoice), $seesPrices],
            'Foto barang rusak' => [$attach(StockDocument::query()->latest('id')->firstOrFail(), AttachmentKind::Photo), $everyone],
            'Foto lapangan' => [$attach(AttendanceSheet::query()->firstOrFail(), AttachmentKind::SitePhoto), $everyone],
            'Surat dokter' => [$attach(AttendanceSheet::query()->firstOrFail(), AttachmentKind::AbsenceLetter), ['clerk', 'owner']],
            'Tanda terima kasbon' => [$attach(CashAdvance::query()->sole(), AttachmentKind::PaymentReceipt), $seesPrices],
            'Perjanjian sewa' => [$attach(EquipmentRental::query()->sole(), AttachmentKind::Agreement), $seesPrices],
            'Kuitansi angkutan' => [$attach($this->transport, AttachmentKind::PaymentReceipt), $seesPrices],
        ];

        foreach ($files as $name => [$document, $readers]) {
            $opened = array_values(array_filter($everyone, fn (string $person): bool => $this->actingAs($this->staff[$person])->get(route('projects.documents.file', [$this->project, $document, 1]))->isOk()));
            $this->assertSame([$name, $readers], [$name, $opened]);
        }

        $this->actingAs($this->memberOf(Project::factory()->create(), DefaultRole::FinanceOfficer))
            ->get(route('projects.documents.file', [$this->project, $files['Bon penerimaan'][0], 1]))->assertNotFound();
    }
}
