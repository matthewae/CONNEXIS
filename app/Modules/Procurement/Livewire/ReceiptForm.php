<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Documents\AttachmentKind;
use App\Core\Documents\DocumentFileType;
use App\Core\Documents\Rules\AllowedDocumentFile;
use App\Core\Documents\UploadLimit;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Checks in what a vendor delivered. Everything that is still expected is filled in already, so a
 * complete delivery needs only a look and a photo of the receipt.
 */
class ReceiptForm extends Component
{
    use ShowsBusinessRules, WithFileUploads;

    #[Locked]
    public Project $project;

    #[Locked]
    public PurchaseOrder $order;

    #[Locked]
    public ?GoodsReceipt $receipt = null;

    public string $warehouse_id = '';

    public string $received_on = '';

    public string $delivery_note_number = '';

    public string $notes = '';

    public ?TemporaryUploadedFile $file = null;

    /** @var array<int, array{quantity: string, rejected_quantity: string, rejection_reason: string}> per line of the purchase */
    public array $lines = [];

    public function mount(WarehouseDirectory $warehouses, Project $project, ?PurchaseOrder $order = null, ?GoodsReceipt $receipt = null): void
    {
        $this->authorize('inventory.manage', $project);

        if ($receipt?->exists) {
            $this->receipt = $receipt;
            $order = $receipt->order;
        }

        abort_unless($order?->project_id === $project->id && $order->status->isReceivable() && ($this->receipt === null || $this->receipt->status === GoodsReceiptStatus::Draft), 404);

        $this->order = $order;
        $stored = $this->receipt?->items->keyBy('purchase_order_item_id');

        $this->fill([
            'warehouse_id' => (string) ($this->receipt->warehouse_id ?? array_key_first($warehouses->options(auth()->user(), $project)) ?? ''),
            'received_on' => ($this->receipt->received_on ?? today())->toDateString(),
            'delivery_note_number' => (string) $this->receipt?->delivery_note_number,
            'notes' => (string) $this->receipt?->notes,
            'lines' => $this->expected()->mapWithKeys(fn (PurchaseOrderItem $line): array => [$line->id => [
                'quantity' => match (true) {
                    $stored === null => IndonesianNumber::format($line->inPurchaseUnit($line->outstandingBase())),
                    default => IndonesianNumber::format($stored->get($line->id)->quantity ?? '0'),
                },
                'rejected_quantity' => IndonesianNumber::format($stored?->get($line->id)->rejected_quantity ?? '0'),
                'rejection_reason' => (string) $stored?->get($line->id)?->rejection_reason,
            ]])->all(),
        ]);
    }

    public function save(SaveGoodsReceipt $save, UploadLimit $limit, bool $finalize = false): void
    {
        $data = $this->validate([
            'warehouse_id' => ['nullable', 'integer'],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'delivery_note_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', new AllowedDocumentFile, "max:{$limit->kilobytes()}"],
            'lines' => ['required', 'array'],
            'lines.*.quantity' => ['nullable', new IndonesianDecimal(max: '9999999', decimals: 4)],
            'lines.*.rejected_quantity' => ['nullable', new IndonesianDecimal(max: '9999999', decimals: 4)],
            'lines.*.rejection_reason' => ['nullable', 'string', 'max:300'],
        ], ['received_on.before_or_equal' => 'Tanggal terima tidak bisa setelah hari ini.'], [
            'warehouse_id' => 'gudang', 'received_on' => 'tanggal terima', 'delivery_note_number' => 'nomor surat jalan', 'notes' => 'catatan', 'file' => 'foto bon',
            'lines.*.quantity' => 'jumlah', 'lines.*.rejected_quantity' => 'jumlah ditolak', 'lines.*.rejection_reason' => 'alasan',
        ]);

        $receipt = $save->handle(auth()->user(), $this->order, $this->receipt, [
            'warehouse_id' => (int) $data['warehouse_id'] ?: null,
            'received_on' => $data['received_on'],
            'delivery_note_number' => $data['delivery_note_number'] ?: null,
            'notes' => $data['notes'] ?: null,
        ], $this->delivered($data['lines']), $data['file'] ?? null, $finalize);

        session()->flash('toast', $finalize ? 'Penerimaan difinalkan. Barangnya sudah masuk stok.' : "{$receipt->number} disimpan, belum masuk stok.");
        $this->redirectRoute('procurement.receipts.show', [$this->project, $receipt]);
    }

    public function render(WarehouseDirectory $warehouses, Settings $settings, UploadLimit $limit): View
    {
        $this->authorize('inventory.manage', $this->project);

        return view('procurement::receipts.form', [
            'expected' => $this->expected(),
            'warehouses' => $warehouses->options(auth()->user(), $this->project),
            'hasReceipt' => $this->order->hasAttachment(AttachmentKind::Receipt) || $this->receipt?->hasAttachment(AttachmentKind::Receipt) === true,
            'needsReceipt' => (bool) $settings->get('procurement.receipt.required'),
            'accept' => DocumentFileType::accept(),
            'maxBytes' => $limit->bytes(),
        ])->title('Terima barang');
    }

    /**
     * @return Collection<int, PurchaseOrderItem>
     */
    private function expected(): Collection
    {
        return $this->order->items()->with('item', 'unit')->get()
            ->filter(fn (PurchaseOrderItem $line): bool => $line->outstandingBase()->isPositive())
            ->values();
    }

    /**
     * Leave out what did not arrive with this delivery.
     *
     * @param  array<int, array{quantity: ?string, rejected_quantity: ?string, rejection_reason: ?string}>  $lines
     * @return non-empty-list<array{purchase_order_item_id: int, quantity: string, rejected_quantity: string, rejection_reason: ?string}>
     */
    private function delivered(array $lines): array
    {
        $delivered = [];

        foreach ($lines as $id => $line) {
            $quantity = IndonesianNumber::parse((string) $line['quantity']) ?? '0';
            $rejected = IndonesianNumber::parse((string) $line['rejected_quantity']) ?? '0';

            if ((float) $rejected > 0 && trim((string) $line['rejection_reason']) === '') {
                throw ValidationException::withMessages(["lines.{$id}.rejection_reason" => 'Tulis kenapa barangnya ditolak.']);
            }

            if ((float) $quantity > 0 || (float) $rejected > 0) {
                $delivered[] = [
                    'purchase_order_item_id' => (int) $id,
                    'quantity' => $quantity,
                    'rejected_quantity' => $rejected,
                    'rejection_reason' => (float) $rejected > 0 ? $line['rejection_reason'] : null,
                ];
            }
        }

        return $delivered !== [] ? $delivered : throw ValidationException::withMessages(['lines' => 'Isi jumlah yang diterima pada paling sedikit satu barang.']);
    }
}
