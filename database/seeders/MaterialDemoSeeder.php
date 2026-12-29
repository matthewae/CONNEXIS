<?php

namespace Database\Seeders;

use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Approvable;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Actions\SetMinimumStock;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\Actions\SavePurchaseOrder;
use App\Modules\Procurement\Actions\SaveRequisition;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Sample requests, purchases, and stock in one project. They go through the same actions as on the screen.
 */
class MaterialDemoSeeder extends Seeder
{
    private Project $project;

    private User $supervisor;

    private User $officer;

    private User $manager;

    private User $finance;

    private User $keeper;

    public function run(): void
    {
        $this->schools();

        if (Requisition::query()->exists()) {
            return;
        }

        $this->project = Project::query()->where('code', 'RUKO-TS')->firstOrFail();
        $this->supervisor = $this->user('pengawas');
        $this->officer = $this->user('pengadaan');
        $this->manager = $this->user('manajer');
        $this->finance = $this->user('keuangan');
        $this->keeper = $this->user('gudang');

        $columns = $this->requisition('Pengecoran kolom lantai 1', 3, ['Semen Portland 50 kg' => '400', 'Besi beton ulir D13, 12 m' => '180', 'Pasir cor' => '25']);
        $this->approve($columns);
        $first = $this->order($columns, ['Semen Portland 50 kg' => ['250', '66500'], 'Besi beton ulir D13, 12 m' => ['180', '141000']], TaxMode::Exclusive, '250000');
        $this->approve($first);
        $this->approve($this->order($columns, ['Semen Portland 50 kg' => ['150', '67000'], 'Pasir cor' => ['25', '310000']], TaxMode::None));

        $this->approve($this->requisition('Bekisting balok lantai 2', 2, ['Paku 7 cm' => '30']));
        $this->requisition('Pasangan dinding lantai 1', 9, ['Semen Portland 50 kg' => '120', 'Pasir cor' => '12']);

        $this->stock(StockDocumentType::Opening, ['Semen Portland 50 kg' => '60', 'Pasir cor' => '8'], 21);
        $this->stock(StockDocumentType::Issue, ['Semen Portland 50 kg' => '45', 'Pasir cor' => '3'], 12, 'Lantai kerja pondasi');
        $this->receive($first, ['Semen Portland 50 kg' => '150', 'Besi beton ulir D13, 12 m' => '180']);
        $this->stock(StockDocumentType::Issue, ['Semen Portland 50 kg' => '80', 'Besi beton ulir D13, 12 m' => '96'], 0, 'Pengecoran kolom lantai 1');
        app(SetMinimumStock::class)->handle($this->keeper, StockBalance::query()
            ->whereRelation('warehouse', 'project_id', $this->project->id)
            ->whereRelation('item', 'name', 'Pasir cor')
            ->firstOrFail(), '6');
    }

    /**
     * Costs in both projects of the school folder, so that its recap has something to compare. It also runs
     * on a computer that was seeded before, where the sample items may have been renamed or removed.
     */
    private function schools(): void
    {
        $this->keeper = $this->user('admin');

        foreach ([
            'ALAM-SD' => [['Semen Portland 50 kg' => '120', 'Pasir cor' => '14'], ['Semen Portland 50 kg' => '86', 'Pasir cor' => '9.5'], 'Perbaikan lantai kelas'],
            'ALAM-SMP' => [['Semen Portland 50 kg' => '60', 'Paku 7 cm' => '20'], ['Semen Portland 50 kg' => '22', 'Paku 7 cm' => '6.5'], 'Pagar sementara'],
        ] as $code => [$opening, $used, $workArea]) {
            $project = Project::query()->where('code', $code)->firstOrFail();
            $names = array_keys($opening);

            if (StockDocument::query()->whereBelongsTo($project)->exists() || Item::query()->whereIn('name', $names)->where('is_active', true)->count() !== count($names)) {
                continue;
            }

            $this->project = $project;
            $this->stock(StockDocumentType::Opening, $opening, 14);
            $this->stock(StockDocumentType::Issue, $used, 6, $workArea);
        }
    }

    /**
     * @param  array<string, string>  $quantities  per item name
     */
    private function requisition(string $purpose, int $neededInDays, array $quantities): Requisition
    {
        $lines = [];

        foreach ($quantities as $name => $quantity) {
            $item = Item::query()->where('name', $name)->firstOrFail();
            $lines[] = ['item_id' => $item->id, 'unit_id' => $item->unit_id, 'quantity' => $quantity, 'notes' => null];
        }

        return app(SaveRequisition::class)->handle($this->supervisor, $this->project, null, [
            'purpose' => $purpose, 'needed_on' => today()->addDays($neededInDays)->toDateString(), 'notes' => null,
        ], $lines, submit: true);
    }

    /**
     * @param  array<string, array{string, string}>  $purchases  quantity and unit price per item name
     */
    private function order(Requisition $requisition, array $purchases, TaxMode $taxMode, string $discount = '0'): PurchaseOrder
    {
        $lines = [];

        foreach ($purchases as $name => [$quantity, $price]) {
            $requested = $requisition->items()->whereRelation('item', 'name', $name)->firstOrFail();
            $lines[] = ['requisition_item_id' => $requested->id, 'unit_id' => $requested->unit_id, 'quantity' => $quantity, 'unit_price' => $price, 'discount_rate' => '0', 'notes' => null];
        }

        return app(SavePurchaseOrder::class)->handle($this->officer, $this->project, null, [
            'vendor_id' => Vendor::query()->where('name', 'TB Contoh Jaya')->firstOrFail()->id,
            'ordered_on' => today()->toDateString(), 'delivery_on' => today()->addDays(2)->toDateString(), 'delivery_address' => 'Bekasi',
            'terms' => 'Dibayar 14 hari setelah barang diterima lengkap.', 'tax_mode' => $taxMode, 'discount_amount' => $discount,
        ], $lines, submit: true);
    }

    /**
     * @param  array<string, string>  $quantities  per item name
     */
    private function stock(StockDocumentType $type, array $quantities, int $daysAgo, ?string $workArea = null): void
    {
        $lines = [];

        foreach ($quantities as $name => $quantity) {
            $item = Item::query()->where('name', $name)->firstOrFail();
            $lines[] = ['item_id' => $item->id, 'unit_id' => $item->unit_id, 'quantity' => $quantity, 'notes' => null];
        }

        app(RecordStockDocument::class)->handle($this->keeper, $this->project, $type, [
            'warehouse_id' => null, 'destination_warehouse_id' => null, 'occurred_on' => today()->subDays($daysAgo)->toDateString(),
            'work_area' => $workArea, 'received_by' => $workArea === null ? null : 'Mandor Slamet', 'reason' => null,
        ], $lines);
    }

    /**
     * @param  array<string, string>  $quantities  per item name
     */
    private function receive(PurchaseOrder $order, array $quantities): void
    {
        $lines = [];

        foreach ($quantities as $name => $quantity) {
            $ordered = $order->items()->whereRelation('item', 'name', $name)->firstOrFail();
            $lines[] = ['purchase_order_item_id' => $ordered->id, 'quantity' => $quantity, 'rejected_quantity' => '0', 'rejection_reason' => null];
        }

        app(SaveGoodsReceipt::class)->handle($this->keeper, $order, null, [
            'warehouse_id' => null, 'received_on' => today()->toDateString(), 'delivery_note_number' => 'SJ-1042', 'notes' => null,
        ], $lines, UploadedFile::fake()->createWithContent('bon.pdf', Pdf::loadHTML('<h1>Contoh bon</h1><p>TB Contoh Jaya</p>')->output()), finalize: true);
    }

    /**
     * Let every step of the flow approve.
     */
    private function approve(Model&Approvable $subject): void
    {
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $subject)->latest('id')->firstOrFail();

        foreach ([$this->manager, $this->finance] as $index => $approver) {
            if ($index < count($request->steps)) {
                app(DecideApproval::class)->approve($approver, $request->id, $index + 1);
            }
        }
    }

    private function user(string $name): User
    {
        return User::query()->where('email', "{$name}@connexis.test")->firstOrFail();
    }
}
