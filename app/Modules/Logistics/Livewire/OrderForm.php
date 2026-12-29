<?php

namespace App\Modules\Logistics\Livewire;

use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Catalog\VendorType;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Logistics\Actions\SaveOrder;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportLine;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\TransportStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Someone who cannot see rates asks for transport here, and never receives a rate or a carrier. For all
 * others it is the order itself.
 */
class OrderForm extends Component
{
    use ShowsBusinessRules;

    private const OWN_VEHICLE = 'own';

    /** Earlier answers to offer while typing, so that the same load gets the same name. */
    private const SUGGESTIONS = 100;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?TransportOrder $order = null;

    public string $transport_type_id = '';

    public string $vendor_id = '';

    public string $origin = '';

    public string $destination = '';

    public string $transported_on = '';

    public string $vehicle_number = '';

    public string $responsible_name = '';

    public string $purchase_order_reference = '';

    public string $notes = '';

    /** @var list<array{key: string, description: string, quantity: string, unit_id: string, unit_price?: string}> */
    public array $lines = [];

    public function mount(Project $project, ?TransportOrder $order = null): void
    {
        $this->authorize(LogisticsAccess::MANAGE, $project);

        if ($order?->exists) {
            abort_unless($order->project_id === $project->id && app(LogisticsAccess::class)->canEdit(auth()->user(), $order, $project), 404);

            $this->order = $order;
            $this->fillFrom($order);

            return;
        }

        $this->order = null;
        $this->transported_on = today()->toDateString();
        $this->responsible_name = auth()->user()->name;
        $this->lines = [['key' => 'first', ...$this->blankLine()]];
    }

    public function save(SaveOrder $save, bool $submit = false): void
    {
        $canSeeRates = $this->canSeeRates();
        $data = $this->validate([
            'transport_type_id' => ['required', Rule::exists('transport_types', 'id')],
            'origin' => ['required', 'string', 'max:200'],
            'destination' => ['required', 'string', 'max:200'],
            'transported_on' => ['required', 'date_format:Y-m-d'],
            'vehicle_number' => ['nullable', 'string', 'max:100'],
            'responsible_name' => ['required', 'string', 'max:100'],
            'purchase_order_reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'max:30'],
            'lines.*.description' => ['required', 'string', 'max:100'],
            'lines.*.quantity' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4, exclusiveMin: true)],
            'lines.*.unit_id' => ['required', Rule::exists('units', 'id')],
            ...$canSeeRates ? [
                'vendor_id' => ['required', Rule::when($this->vendor_id !== self::OWN_VEHICLE, [Rule::exists('vendors', 'id')])],
                'lines.*.unit_price' => ['required', new IndonesianDecimal(max: '9999999999', exclusiveMin: true)],
            ] : [],
        ], [
            'lines.required' => 'Isi paling sedikit satu muatan.',
            'transported_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], [
            'transport_type_id' => 'jenis angkutan', 'vendor_id' => 'pelaksana', 'origin' => 'lokasi muat', 'destination' => 'tujuan',
            'transported_on' => 'tanggal', 'vehicle_number' => 'nomor kendaraan', 'responsible_name' => 'penanggung jawab',
            'purchase_order_reference' => 'nomor PO', 'notes' => 'catatan', 'lines' => 'muatan',
            'lines.*.description' => 'muatan', 'lines.*.quantity' => 'volume', 'lines.*.unit_id' => 'satuan', 'lines.*.unit_price' => 'tarif',
        ]);

        $order = $save->handle(auth()->user(), $this->project, $this->order, [
            'transport_type_id' => (int) $data['transport_type_id'],
            'vendor_id' => $canSeeRates && $data['vendor_id'] !== self::OWN_VEHICLE ? (int) $data['vendor_id'] : null,
            'origin' => trim($data['origin']),
            'destination' => trim($data['destination']),
            'transported_on' => Carbon::createFromFormat('!Y-m-d', $data['transported_on']),
            'vehicle_number' => trim((string) $data['vehicle_number']) ?: null,
            'responsible_name' => trim($data['responsible_name']),
            'purchase_order_reference' => trim((string) $data['purchase_order_reference']) ?: null,
            'notes' => trim((string) $data['notes']) ?: null,
        ], array_map(fn (array $line): array => [
            'description' => trim($line['description']),
            'unit_id' => (int) $line['unit_id'],
            'quantity' => (string) IndonesianNumber::parse($line['quantity']),
            'rate' => $canSeeRates ? IndonesianNumber::parse($line['unit_price']) : null,
        ], array_values($data['lines'])), $submit && $canSeeRates);

        session()->flash('toast', match (true) {
            $order->status === TransportStatus::Pending => 'Order diajukan. Penyetuju sudah diberi tahu.',
            $order->status === TransportStatus::Requested => "Permintaan {$order->number} disimpan. Tarifnya diisi Petugas Logistik.",
            default => "{$order->number} disimpan, belum diajukan.",
        });
        $this->redirectRoute('logistics.orders.show', [$this->project, $order]);
    }

    public function render(): View
    {
        $this->authorize(LogisticsAccess::MANAGE, $this->project);

        $earlier = TransportOrder::query()->whereBelongsTo($this->project)->latest('id')->limit(self::SUGGESTIONS);

        return view('logistics::orders.form', [
            'canSeeRates' => $this->canSeeRates(),
            'types' => TransportType::query()->where('is_active', true)->orWhere('id', $this->order?->transport_type_id)->orderBy('name')->get(['id', 'name']),
            'vendors' => $this->canSeeRates() ? $this->vendors() : collect(),
            'units' => Unit::query()->orderBy('symbol')->get(['id', 'symbol', 'name']),
            'blank' => $this->blankLine(),
            'places' => $earlier->get(['origin', 'destination'])
                ->flatMap(fn (TransportOrder $order): array => [$order->origin, $order->destination])
                ->prepend($this->project->location)
                ->filter()->unique()->values(),
            'loads' => TransportLine::query()->whereHas('order', fn ($orders) => $orders->whereBelongsTo($this->project))
                ->latest('id')->limit(self::SUGGESTIONS)->pluck('description')->unique()->values(),
        ])->title($this->order === null ? 'Buat order angkutan' : "Ubah {$this->order->number}");
    }

    private function canSeeRates(): bool
    {
        return auth()->user()->can(LogisticsAccess::SEE_RATES, $this->project);
    }

    /**
     * Carriers first, because they are what someone looks for here.
     *
     * @return Collection<string, Collection<int, Vendor>>
     */
    private function vendors(): Collection
    {
        return Vendor::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->order?->vendor_id))
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->toBase()
            ->groupBy(fn (Vendor $vendor): string => $vendor->type === VendorType::Transport ? $vendor->type->label() : 'Vendor lain')
            ->sortKeys();
    }

    /**
     * Rows of someone without access to rates do not even have the field.
     *
     * @return array{description: string, quantity: string, unit_id: string, unit_price?: string}
     */
    private function blankLine(): array
    {
        return [
            'description' => '',
            'quantity' => '',
            'unit_id' => (string) Unit::query()->where('symbol', 'rit')->value('id'),
            ...$this->canSeeRates() ? ['unit_price' => ''] : [],
        ];
    }

    private function fillFrom(TransportOrder $order): void
    {
        $canSeeRates = $this->canSeeRates();

        $this->fill([
            'transport_type_id' => (string) $order->transport_type_id,
            'vendor_id' => match (true) {
                ! $canSeeRates, $order->status === TransportStatus::Requested => '',
                default => (string) ($order->vendor_id ?? self::OWN_VEHICLE),
            },
            'origin' => $order->origin,
            'destination' => $order->destination,
            'transported_on' => $order->transported_on->toDateString(),
            'vehicle_number' => (string) $order->vehicle_number,
            'responsible_name' => $order->responsible_name,
            'purchase_order_reference' => (string) $order->purchase_order_reference,
            'notes' => (string) $order->notes,
            'lines' => array_values($order->lines->map(fn (TransportLine $line): array => [
                'key' => "saved-{$line->id}",
                'description' => $line->description,
                'quantity' => IndonesianNumber::format($line->planned_quantity),
                'unit_id' => (string) $line->unit_id,
                ...$canSeeRates ? ['unit_price' => $line->rate === null ? '' : IndonesianNumber::format($line->rate)] : [],
            ])->all()),
        ]);
    }
}
