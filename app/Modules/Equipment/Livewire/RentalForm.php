<?php

namespace App\Modules\Equipment\Livewire;

use App\Core\Catalog\ItemOptions;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Equipment\Actions\SaveRental;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\RateBasis;
use App\Modules\Procurement\Contracts\RequestedUnits;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use App\Modules\Procurement\Contracts\TaxMode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A rental takes equipment from approved requests, from the catalog, or from both.
 */
class RentalForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?EquipmentRental $rental = null;

    public string $vendor_id = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $delivery_address = '';

    public string $terms = '';

    public string $mobilization_cost = '0';

    public string $tax_mode = TaxMode::None->value;

    /** @var list<array{key: string, source: string, quantity: string, duration: string, unit_price: string, rate_basis: string, notes: string}> */
    public array $lines = [];

    public function mount(RequestFulfilment $requests, Project $project, ?EquipmentRental $rental = null): void
    {
        $this->ensureAllowed($project);

        if ($rental?->exists) {
            abort_unless($rental->project_id === $project->id && $rental->status->isEditable(), 404);

            $this->rental = $rental;
            $this->fillFrom($rental);

            return;
        }

        $this->starts_on = today()->toDateString();
        $this->delivery_address = (string) $project->location;
        $this->startFromRequest($requests->open($project), request()->integer('permintaan'));
    }

    public function save(SaveRental $save, ItemOptions $items, RequestFulfilment $requests, bool $submit = false): void
    {
        $data = $this->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'delivery_address' => ['nullable', 'string', 'max:300'],
            'terms' => ['nullable', 'string', 'max:1000'],
            'mobilization_cost' => ['required', new IndonesianDecimal(max: '99999999999')],
            'tax_mode' => ['required', Rule::enum(TaxMode::class)],
            'lines' => ['required', 'array', 'max:50'],
            'lines.*.source' => ['required', 'string', 'distinct', Rule::in(array_column($this->options($items, $requests), 'id'))],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'lines.*.duration' => ['required', new IndonesianDecimal(max: '99999', exclusiveMin: true)],
            'lines.*.unit_price' => ['required', new IndonesianDecimal(max: '9999999999', exclusiveMin: true)],
            'lines.*.rate_basis' => ['required', Rule::enum(RateBasis::class)],
            'lines.*.notes' => ['nullable', 'string', 'max:300'],
        ], [
            'lines.required' => 'Pilih paling sedikit satu alat.',
            'lines.*.source.in' => 'Alat ini sudah tidak bisa dipilih. Hapus barisnya, lalu pilih lagi.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak bisa sebelum tanggal mulai.',
        ], [
            'vendor_id' => 'vendor', 'starts_on' => 'tanggal mulai', 'ends_on' => 'tanggal selesai', 'delivery_address' => 'alamat kirim',
            'terms' => 'syarat', 'mobilization_cost' => 'biaya mobilisasi', 'tax_mode' => 'PPN', 'lines' => 'alat',
            'lines.*.quantity' => 'jumlah', 'lines.*.duration' => 'lama', 'lines.*.unit_price' => 'tarif', 'lines.*.rate_basis' => 'cara menghitung',
            'lines.*.notes' => 'catatan',
        ]);
        $requested = collect($requests->open($this->project, $this->rental))->keyBy('lineId');

        $rental = $save->handle(auth()->user(), $this->project, $this->rental, [
            'vendor_id' => (int) $data['vendor_id'],
            'starts_on' => Carbon::createFromFormat('!Y-m-d', $data['starts_on']),
            'ends_on' => Carbon::createFromFormat('!Y-m-d', $data['ends_on']),
            'delivery_address' => $data['delivery_address'] ?: null,
            'terms' => $data['terms'] ?: null,
            'mobilization_cost' => (string) IndonesianNumber::parse($data['mobilization_cost']),
            'tax_mode' => TaxMode::from($data['tax_mode']),
        ], array_map(function (array $line) use ($requested): array {
            [$kind, $id] = explode('-', $line['source']);

            return [
                'requisition_item_id' => $kind === 'request' ? (int) $id : null,
                'item_id' => $kind === 'request' ? $requested[(int) $id]->itemId : (int) $id,
                'quantity' => (int) $line['quantity'],
                'duration' => (string) IndonesianNumber::parse($line['duration']),
                'rate' => (string) IndonesianNumber::parse($line['unit_price']),
                'rate_basis' => RateBasis::from($line['rate_basis']),
                'notes' => $line['notes'] ?: null,
            ];
        }, array_values($data['lines'])), $submit);

        session()->flash('toast', $submit ? 'Sewa diajukan. Penyetuju sudah diberi tahu.' : "{$rental->number} disimpan, belum diajukan.");
        $this->redirectRoute('equipment.rentals.show', [$this->project, $rental]);
    }

    public function render(ItemOptions $items, RequestFulfilment $requests, Settings $settings): View
    {
        $this->ensureAllowed($this->project);

        return view('equipment::rentals.form', [
            'options' => $this->options($items, $requests),
            'vendors' => Vendor::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->rental?->vendor_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'bases' => RateBasis::cases(),
            'taxModes' => TaxMode::cases(),
            'taxRate' => IndonesianNumber::format($settings->get('procurement.tax.rate')),
            'taxPortion' => array_map(intval(...), explode('/', $settings->get('procurement.tax.portion'))),
        ])->title($this->rental === null ? 'Buat sewa alat' : "Ubah {$this->rental->number}");
    }

    private function ensureAllowed(Project $project): void
    {
        $this->authorize(EquipmentAccess::MANAGE_RENTALS, $project);
        $this->authorize(EquipmentAccess::SEE_PRICES, $project);
    }

    /**
     * Open requests first, then everything in the catalog that is followed per unit.
     *
     * @return list<array<string, mixed>>
     */
    private function options(ItemOptions $items, RequestFulfilment $requests): array
    {
        $saved = $this->rental?->items->pluck('item_id')->all() ?? [];
        $catalog = collect($items->all(array_values($saved), ItemTracking::Unit))->keyBy('id');
        $requested = $requests->open($this->project, $this->rental);
        $extra = $items->only(array_values(array_diff(array_map(fn (RequestedUnits $request): int => $request->itemId, $requested), $catalog->keys()->all())));

        return [
            ...array_map(fn (RequestedUnits $request): array => [
                ...($catalog[$request->itemId] ?? $extra[$request->itemId]),
                'id' => "request-{$request->lineId}",
                'group' => "Diminta di {$request->number}",
                'detail' => "{$request->count} unit diminta di {$request->number}",
                'defaults' => ['quantity' => (string) $request->count],
            ], $requested),
            ...array_values($catalog->map(fn (array $item): array => [...$item, 'id' => "item-{$item['id']}"])->all()),
        ];
    }

    private function fillFrom(EquipmentRental $rental): void
    {
        $this->fill([
            'vendor_id' => (string) $rental->vendor_id,
            'starts_on' => $rental->starts_on->toDateString(),
            'ends_on' => $rental->ends_on->toDateString(),
            'delivery_address' => (string) $rental->delivery_address,
            'terms' => (string) $rental->terms,
            'mobilization_cost' => IndonesianNumber::format($rental->mobilization_cost),
            'tax_mode' => $rental->tax_mode->value,
            'lines' => array_values($rental->items->map(fn (EquipmentRentalItem $line): array => [
                'key' => "saved-{$line->id}",
                'source' => $line->requisition_item_id === null ? "item-{$line->item_id}" : "request-{$line->requisition_item_id}",
                'quantity' => (string) $line->quantity,
                'duration' => IndonesianNumber::format($line->duration),
                'unit_price' => IndonesianNumber::format($line->rate),
                'rate_basis' => $line->rate_basis->value,
                'notes' => (string) $line->notes,
            ])->all()),
        ]);
    }

    /**
     * Opened from a request: everything that is still open in it is already filled in.
     *
     * @param  list<RequestedUnits>  $open
     */
    private function startFromRequest(array $open, int $requisitionId): void
    {
        foreach ($open as $request) {
            if ($request->requisitionId === $requisitionId) {
                $this->lines[] = [
                    'key' => "requested-{$request->lineId}",
                    'source' => "request-{$request->lineId}",
                    'quantity' => (string) $request->count,
                    'duration' => '1',
                    'unit_price' => '',
                    'rate_basis' => RateBasis::Month->value,
                    'notes' => '',
                ];
            }
        }
    }
}
