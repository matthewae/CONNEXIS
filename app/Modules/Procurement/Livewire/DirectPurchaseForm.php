<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Catalog\Models\Vendor;
use App\Core\Documents\DocumentFileType;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Procurement\Actions\RecordDirectPurchase;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Queries\PurchaseOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Goods that someone bought in cash at a shop: purchase, receipt, and stock in one form.
 */
class DirectPurchaseForm extends Component
{
    use ShowsBusinessRules, WithFileUploads;

    #[Locked]
    public Project $project;

    public string $vendor_id = '';

    public string $ordered_on = '';

    public string $warehouse_id = '';

    public string $tax_mode = TaxMode::None->value;

    public string $discount_amount = '0';

    public ?TemporaryUploadedFile $file = null;

    /** @var list<array{key: string, choice: string, unit_id: string, quantity: string, unit_price: string, discount_rate: string}> */
    public array $lines = [];

    public function mount(WarehouseDirectory $warehouses, Project $project): void
    {
        $this->ensureAllowed($project);

        $this->ordered_on = today()->toDateString();
        $this->warehouse_id = (string) (array_key_first($warehouses->options(auth()->user(), $project)) ?? '');
    }

    public function save(RecordDirectPurchase $record, Settings $settings, UploadLimit $limit): void
    {
        $data = $this->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')],
            'ordered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'warehouse_id' => ['nullable', 'integer'],
            'tax_mode' => ['required', Rule::enum(TaxMode::class)],
            'discount_amount' => ['required', new IndonesianDecimal],
            'file' => [$settings->get('procurement.receipt.required') ? 'required' : 'nullable', new AllowedDocumentFile, "max:{$limit->kilobytes()}"],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.choice' => ['required', 'regex:/^[pb]\d+$/', 'distinct'],
            'lines.*.unit_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4, exclusiveMin: true)],
            'lines.*.unit_price' => ['required', new IndonesianDecimal(max: '99999999999')],
            'lines.*.discount_rate' => ['required', new IndonesianDecimal(max: '100')],
        ], [
            'lines.required' => 'Pilih paling sedikit satu barang.',
            'file.required' => 'Pilih foto bonnya dulu, lalu tunggu sampai selesai diunggah.',
            'ordered_on.before_or_equal' => 'Tanggal beli tidak bisa setelah hari ini.',
        ], [
            'vendor_id' => 'toko', 'ordered_on' => 'tanggal beli', 'warehouse_id' => 'gudang', 'tax_mode' => 'PPN', 'discount_amount' => 'potongan harga', 'file' => 'foto bon',
            'lines' => 'barang', 'lines.*.unit_id' => 'satuan', 'lines.*.quantity' => 'jumlah', 'lines.*.unit_price' => 'harga satuan', 'lines.*.discount_rate' => 'potongan',
        ]);

        $order = $record->handle(auth()->user(), $this->project, [
            'vendor_id' => (int) $data['vendor_id'],
            'ordered_on' => $data['ordered_on'],
            'warehouse_id' => (int) $data['warehouse_id'] ?: null,
            'tax_mode' => TaxMode::from($data['tax_mode']),
            'discount_amount' => (string) IndonesianNumber::parse($data['discount_amount']),
        ], array_map(fn (array $line): array => [
            'requisition_item_id' => $line['choice'][0] === 'p' ? (int) substr($line['choice'], 1) : null,
            'item_id' => $line['choice'][0] === 'b' ? (int) substr($line['choice'], 1) : null,
            'unit_id' => (int) $line['unit_id'],
            'quantity' => (string) IndonesianNumber::parse($line['quantity']),
            'unit_price' => (string) IndonesianNumber::parse($line['unit_price']),
            'discount_rate' => (string) IndonesianNumber::parse($line['discount_rate']),
            'notes' => null,
        ], array_values($data['lines'])), $data['file'] ?? null);

        session()->flash('toast', "{$order->number} dicatat. {$order->receipts()->firstOrFail()->arrivalNote()}");
        $this->redirectRoute('procurement.orders.show', [$this->project, $order]);
    }

    public function render(PurchaseOptions $purchasable, WarehouseDirectory $warehouses, Settings $settings, UploadLimit $limit): View
    {
        $this->ensureAllowed($this->project);

        return view('procurement::orders.direct', [
            'options' => $purchasable->anything($this->project),
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'warehouses' => $warehouses->options(auth()->user(), $this->project),
            'limit' => IndonesianNumber::rupiah($settings->get('procurement.direct.limit', $this->project)),
            'needsReceipt' => (bool) $settings->get('procurement.receipt.required'),
            'accept' => DocumentFileType::accept(),
            'maxBytes' => $limit->bytes(),
            'taxModes' => TaxMode::cases(),
            'taxRate' => IndonesianNumber::format($settings->get('procurement.tax.rate')),
            'taxPortion' => array_map(intval(...), explode('/', $settings->get('procurement.tax.portion'))),
        ])->title('Beli tunai');
    }

    private function ensureAllowed(Project $project): void
    {
        $this->authorize('procurement.orders.manage', $project);
        $this->authorize('internal-prices.view', $project);
    }
}
