<?php

namespace App\Modules\Inventory\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Queries\StockOptions;
use App\Modules\Inventory\Queries\WarehouseAccess;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One form for goods that leave, transfers, counts, and opening stock. They differ in a few fields only.
 */
class DocumentForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public StockDocumentType $kind;

    public string $warehouse_id = '';

    public string $destination_warehouse_id = '';

    public string $occurred_on = '';

    public string $work_area = '';

    public string $received_by = '';

    public string $reason = '';

    /** @var list<array{key: string, item_id: string, unit_id: string, quantity: string, unit_price: string, notes: string}> */
    public array $lines = [];

    public function mount(WarehouseAccess $warehouses, Project $project, string $type): void
    {
        $this->authorize('inventory.manage', $project);

        $kind = StockDocumentType::fromSlug($type);
        abort_if($kind === null || $kind === StockDocumentType::Return, 404);

        $this->kind = $kind;
        $this->occurred_on = today()->toDateString();
        $this->warehouse_id = (string) (array_key_first($warehouses->options(auth()->user(), $project)) ?? '');
    }

    public function save(RecordStockDocument $record): void
    {
        $isIssue = $this->kind === StockDocumentType::Issue;
        $isCount = $this->kind === StockDocumentType::Adjustment;
        $data = $this->validate([
            'warehouse_id' => ['nullable', 'integer'],
            'destination_warehouse_id' => [$this->kind === StockDocumentType::Transfer ? 'required' : 'nullable', 'integer', 'different:warehouse_id'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'work_area' => [$isIssue ? 'required' : 'nullable', 'string', 'max:200'],
            'received_by' => ['nullable', 'string', 'max:150'],
            'reason' => [$isCount ? 'required' : 'nullable', 'string', 'max:200'],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.item_id' => ['required', 'integer', 'distinct'],
            'lines.*.unit_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4, exclusiveMin: ! $isCount)],
            'lines.*.unit_price' => ['nullable', new IndonesianDecimal(max: '99999999999')],
            'lines.*.notes' => ['nullable', 'string', 'max:300'],
        ], [
            'lines.required' => 'Pilih paling sedikit satu barang.',
            'occurred_on.before_or_equal' => 'Tanggalnya tidak bisa setelah hari ini.',
            'destination_warehouse_id.different' => 'Pilih gudang yang berbeda dengan gudang asal.',
        ], [
            'warehouse_id' => 'gudang', 'destination_warehouse_id' => 'gudang tujuan', 'occurred_on' => 'tanggal', 'work_area' => 'kegunaan',
            'received_by' => 'penerima', 'reason' => 'keterangan', 'lines' => 'barang', 'lines.*.unit_id' => 'satuan', 'lines.*.quantity' => 'jumlah',
            'lines.*.unit_price' => 'harga satuan', 'lines.*.notes' => 'catatan',
        ]);

        $document = $record->handle(auth()->user(), $this->project, $this->kind, [
            'warehouse_id' => (int) $data['warehouse_id'] ?: null,
            'destination_warehouse_id' => (int) $data['destination_warehouse_id'] ?: null,
            'occurred_on' => $data['occurred_on'],
            'work_area' => $data['work_area'] ?: null,
            'received_by' => $data['received_by'] ?: null,
            'reason' => $data['reason'] ?: null,
        ], array_map(fn (array $line): array => [
            'item_id' => (int) $line['item_id'],
            'unit_id' => (int) $line['unit_id'],
            'quantity' => (string) IndonesianNumber::parse($line['quantity']),
            'unit_price' => ($line['unit_price'] ?? '') === '' ? null : IndonesianNumber::parse($line['unit_price']),
            'notes' => $line['notes'] ?: null,
        ], array_values($data['lines'])));

        session()->flash('toast', $document->status === StockDocumentStatus::Pending
            ? 'Hasil hitung diajukan. Stok berubah setelah disetujui.'
            : "{$this->kind->label()} dicatat sebagai {$document->number}.");
        $this->redirectRoute('inventory.documents.show', [$this->project, $document]);
    }

    public function render(WarehouseAccess $warehouses, StockOptions $options): View
    {
        $this->authorize('inventory.manage', $this->project);

        $user = auth()->user();
        $sources = $warehouses->options($user, $this->project);
        $leaves = $this->kind === StockDocumentType::Issue || $this->kind === StockDocumentType::Transfer;

        return view('inventory::documents.form', [
            'options' => $options->in(array_keys($sources), onlyInStock: $leaves),
            'sources' => $sources,
            'destinations' => $this->kind === StockDocumentType::Transfer
                ? $warehouses->destinations($user)->mapWithKeys(fn (Warehouse $warehouse): array => [$warehouse->id => $warehouse->project_id === $this->project->id || $warehouse->isCentral() ? $warehouse->label() : "{$warehouse->name}, {$warehouse->project?->name}"])->all()
                : [],
            'canSetPrice' => $this->kind === StockDocumentType::Opening && $user->can('internal-prices.view', $this->project),
        ])->title($this->kind->label());
    }
}
