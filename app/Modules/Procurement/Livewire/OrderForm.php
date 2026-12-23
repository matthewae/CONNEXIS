<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Catalog\Models\Vendor;
use App\Core\Catalog\ReferencePrices;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Procurement\Actions\SavePurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\PurchaseOrderType;
use App\Modules\Procurement\Queries\OrderableLines;
use App\Modules\Procurement\TaxMode;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class OrderForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?PurchaseOrder $order = null;

    public string $vendor_id = '';

    public string $ordered_on = '';

    public string $delivery_on = '';

    public string $delivery_address = '';

    public string $terms = '';

    public string $tax_mode = TaxMode::None->value;

    public string $discount_amount = '0';

    /** @var list<array{key: string, requisition_item_id: string, unit_id: string, quantity: string, unit_price: string, discount_rate: string, notes: string}> */
    public array $lines = [];

    public function mount(OrderableLines $orderable, Project $project, ?PurchaseOrder $order = null): void
    {
        $this->ensureAllowed($project);

        if ($order?->exists) {
            abort_unless($order->project_id === $project->id && $order->type === PurchaseOrderType::Order && $order->status->isEditable(), 404);

            $this->order = $order;
            $this->fillFrom($order);

            return;
        }

        $this->ordered_on = today()->toDateString();
        $this->delivery_address = (string) $project->location;
        $this->startFromRequisition($orderable, request()->integer('permintaan'));
    }

    public function save(SavePurchaseOrder $save, bool $submit = false): void
    {
        $data = $this->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')],
            'ordered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'delivery_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:ordered_on'],
            'delivery_address' => ['nullable', 'string', 'max:300'],
            'terms' => ['nullable', 'string', 'max:1000'],
            'tax_mode' => ['required', Rule::enum(TaxMode::class)],
            'discount_amount' => ['required', new IndonesianDecimal],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.requisition_item_id' => ['required', 'integer', 'distinct'],
            'lines.*.unit_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4, exclusiveMin: true)],
            'lines.*.unit_price' => ['required', new IndonesianDecimal(max: '99999999999')],
            'lines.*.discount_rate' => ['required', new IndonesianDecimal(max: '100')],
            'lines.*.notes' => ['nullable', 'string', 'max:300'],
        ], [
            'lines.required' => 'Pilih paling sedikit satu barang.',
            'ordered_on.before_or_equal' => 'Tanggal PO tidak bisa setelah hari ini.',
            'delivery_on.after_or_equal' => 'Tanggal kirim tidak bisa sebelum tanggal PO.',
        ], [
            'vendor_id' => 'vendor', 'ordered_on' => 'tanggal PO', 'delivery_on' => 'tanggal kirim', 'delivery_address' => 'alamat kirim',
            'terms' => 'syarat', 'tax_mode' => 'PPN', 'discount_amount' => 'potongan harga', 'lines' => 'barang',
            'lines.*.unit_id' => 'satuan', 'lines.*.quantity' => 'jumlah', 'lines.*.unit_price' => 'harga satuan', 'lines.*.discount_rate' => 'potongan',
            'lines.*.notes' => 'catatan',
        ]);

        $order = $save->handle(auth()->user(), $this->project, $this->order, [
            'vendor_id' => (int) $data['vendor_id'],
            'ordered_on' => $data['ordered_on'],
            'delivery_on' => $data['delivery_on'] ?: null,
            'delivery_address' => $data['delivery_address'] ?: null,
            'terms' => $data['terms'] ?: null,
            'tax_mode' => TaxMode::from($data['tax_mode']),
            'discount_amount' => (string) IndonesianNumber::parse($data['discount_amount']),
        ], array_map(fn (array $line): array => [
            'requisition_item_id' => (int) $line['requisition_item_id'],
            'unit_id' => (int) $line['unit_id'],
            'quantity' => (string) IndonesianNumber::parse($line['quantity']),
            'unit_price' => (string) IndonesianNumber::parse($line['unit_price']),
            'discount_rate' => (string) IndonesianNumber::parse($line['discount_rate']),
            'notes' => $line['notes'] ?: null,
        ], array_values($data['lines'])), $submit);

        session()->flash('toast', $submit ? 'PO diajukan. Penyetuju sudah diberi tahu.' : "{$order->number} disimpan, belum diajukan.");
        $this->redirectRoute('procurement.orders.show', [$this->project, $order]);
    }

    public function render(OrderableLines $orderable, Settings $settings): View
    {
        $this->ensureAllowed($this->project);

        return view('procurement::orders.form', [
            'options' => $this->withPrices($orderable->options($this->project, $this->order?->id)),
            'vendors' => Vendor::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->order?->vendor_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'taxModes' => TaxMode::cases(),
            'taxRate' => IndonesianNumber::format($settings->get('procurement.tax.rate')),
            'taxPortion' => array_map(intval(...), explode('/', $settings->get('procurement.tax.portion'))),
        ])->title($this->order === null ? 'Buat PO' : "Ubah {$this->order->number}");
    }

    private function ensureAllowed(Project $project): void
    {
        $this->authorize('procurement.orders.manage', $project);
        $this->authorize('internal-prices.view', $project);
    }

    private function fillFrom(PurchaseOrder $order): void
    {
        $this->fill([
            'vendor_id' => (string) $order->vendor_id,
            'ordered_on' => $order->ordered_on->toDateString(),
            'delivery_on' => (string) $order->delivery_on?->toDateString(),
            'delivery_address' => (string) $order->delivery_address,
            'terms' => (string) $order->terms,
            'tax_mode' => $order->tax_mode->value,
            'discount_amount' => IndonesianNumber::format($order->discount_amount),
            'lines' => array_values($order->items->map(fn (PurchaseOrderItem $line): array => [
                'key' => "saved-{$line->id}",
                'requisition_item_id' => (string) $line->requisition_item_id,
                'unit_id' => (string) $line->unit_id,
                'quantity' => IndonesianNumber::format($line->quantity),
                'unit_price' => IndonesianNumber::format($line->unit_price),
                'discount_rate' => IndonesianNumber::format($line->discount_rate),
                'notes' => (string) $line->notes,
            ])->all()),
        ]);
    }

    /**
     * Opened from a request: everything that is still to be bought for it is already filled in.
     */
    private function startFromRequisition(OrderableLines $orderable, int $requisitionId): void
    {
        foreach ($this->withPrices($orderable->options($this->project)) as $option) {
            if ($option['requisition_id'] === $requisitionId) {
                $this->lines[] = [
                    'key' => "requested-{$option['id']}",
                    'requisition_item_id' => (string) $option['id'],
                    'discount_rate' => '0',
                    'notes' => '',
                    ...$option['defaults'],
                ];
            }
        }
    }

    /**
     * Suggest the reference price of the catalog, converted to the unit of the request.
     *
     * @param  list<array<string, mixed>>  $options
     * @return list<array<string, mixed>>
     */
    private function withPrices(array $options): array
    {
        $prices = app(ReferencePrices::class)->for(array_column($options, 'item_id'), $this->project, today());

        return array_map(function (array $option) use ($prices): array {
            $price = $prices[$option['item_id']] ?? null;
            $option['defaults']['unit_price'] = $price === null ? '' : IndonesianNumber::format(BigDecimal::of($price)->multipliedBy($option['factor']), 2);

            return $option;
        }, $options);
    }
}
