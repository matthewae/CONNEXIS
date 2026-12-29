<?php

namespace Tests\Feature\Material;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Approvable;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Actions\IssueReport;
use App\Core\Reporting\ReportFilter;
use App\Models\User;
use App\Modules\Inventory\Actions\RecordReturn;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Material\Reports\MaterialUsageReport;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\Actions\SavePurchaseOrder;
use App\Modules\Procurement\Actions\SaveRequisition;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\RequisitionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialFlowTest extends TestCase
{
    private Project $project;

    /** @var array<string, User> */
    private array $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-06-20 10:00');
        $this->project = Project::factory()->withModules()->create();

        foreach (['supervisor' => DefaultRole::SiteSupervisor, 'manager' => DefaultRole::ProjectManager, 'officer' => DefaultRole::ProcurementOfficer, 'finance' => DefaultRole::FinanceOfficer, 'keeper' => DefaultRole::WarehouseOfficer] as $name => $role) {
            $this->staff[$name] = $this->memberOf($this->project, $role);
        }

        PricingRule::query()->create(['module' => 'material', 'method' => PricingMethod::Percentage, 'value' => '10', 'effective_from' => '2026-01-01']);
    }

    private function approve(Model&Approvable $subject, string ...$approvers): void
    {
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $subject)->firstOrFail();

        foreach ($approvers as $index => $approver) {
            app(DecideApproval::class)->approve($this->staff[$approver], $request->id, $index + 1);
        }
    }

    private function receive(PurchaseOrder $order, string $quantity, string $rejected, string $on): void
    {
        app(SaveGoodsReceipt::class)->handle($this->staff['keeper'], $order, null, [
            'warehouse_id' => null, 'received_on' => $on, 'delivery_note_number' => null, 'notes' => null,
        ], [[
            'purchase_order_item_id' => $order->items()->firstOrFail()->id, 'quantity' => $quantity,
            'rejected_quantity' => $rejected, 'rejection_reason' => $rejected === '0' ? null : 'Pecah',
        ]], UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\n%%EOF"), finalize: true);
    }

    public function test_one_request_can_be_followed_up_to_the_stock_book_and_both_versions_of_the_report(): void
    {
        $cement = Item::factory()->create(['name' => 'Semen Portland', 'code' => 'MAT-0001']);
        $line = ['item_id' => $cement->id, 'unit_id' => $cement->unit_id, 'notes' => null];

        $requisition = app(SaveRequisition::class)->handle($this->staff['supervisor'], $this->project, null, [
            'purpose' => 'Pengecoran kolom', 'needed_on' => '2026-06-22', 'notes' => null,
        ], [[...$line, 'quantity' => '100']], submit: true);
        $this->approve($requisition, 'manager');

        $order = app(SavePurchaseOrder::class)->handle($this->staff['officer'], $this->project, null, [
            'vendor_id' => Vendor::factory()->create()->id, 'ordered_on' => '2026-06-10', 'delivery_on' => null, 'delivery_address' => null,
            'terms' => null, 'tax_mode' => TaxMode::None, 'discount_amount' => '0',
        ], [['requisition_item_id' => $requisition->items()->firstOrFail()->id, 'unit_id' => $cement->unit_id, 'quantity' => '100', 'unit_price' => '66000', 'discount_rate' => '0', 'notes' => null]], submit: true);
        $this->approve($order, 'manager', 'finance');

        $this->receive($order, '60', '2', '2026-06-12');
        $this->assertSame(RequisitionStatus::Purchasing, $requisition->refresh()->status, 'Forty bags are still on their way.');
        $this->receive($order, '40', '0', '2026-06-14');
        $this->assertSame([RequisitionStatus::Completed, PurchaseOrderStatus::Received], [$requisition->refresh()->status, $order->refresh()->status]);

        $issue = app(RecordStockDocument::class)->handle($this->staff['keeper'], $this->project, StockDocumentType::Issue, [
            'warehouse_id' => null, 'destination_warehouse_id' => null, 'occurred_on' => '2026-06-15', 'work_area' => 'Kolom lantai 1', 'received_by' => 'Mandor', 'reason' => null,
        ], [[...$line, 'quantity' => '70']]);
        app(RecordReturn::class)->handle($this->staff['keeper'], $issue, '2026-06-18', [$issue->items()->firstOrFail()->id => '10'], null);

        $ledger = $this->actingAs($this->staff['keeper'])->get(route('material.ledger', $this->project))
            ->assertOk()
            ->assertSeeTextInOrder(['12 Jun 2026', '60', '14 Jun 2026', '40', '100', '15 Jun 2026', '70', '30', '18 Jun 2026', '10', '40']);
        $this->assertShowsNoAmount($ledger);

        $report = app(MaterialUsageReport::class);
        $filter = new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
        $internal = $report->internal($this->staff['finance'], $this->project, $filter)->data['charged']->sole();
        $external = $report->external($this->project, $filter)->data['rows']->sole();

        $this->assertEquals([60, 3960000, 4356000], [$internal->quantity, $internal->total_cost, $internal->total_price]);
        $this->assertEquals([60, 72600, 4356000], [$external->quantity, $external->unit_price, $external->total_price]);
        $this->assertObjectNotHasProperty('total_cost', $external);

        $this->actingAs($this->staff['finance'])->get(route('projects.reports.pdf', [$this->project, 'pemakaian-material', 'internal', ...$filter->toQuery()]))->assertOk();
        $issued = app(IssueReport::class)->handle($this->staff['finance'], $report, $this->project, $filter);
        $this->get(route('projects.documents.file', [$this->project, $issued->document_id, 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
