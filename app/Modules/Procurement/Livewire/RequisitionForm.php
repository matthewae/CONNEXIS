<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Catalog\ItemOptions;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Procurement\Actions\SaveRequisition;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class RequisitionForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?Requisition $requisition = null;

    public string $purpose = '';

    public string $needed_on = '';

    public string $notes = '';

    /** @var list<array{key: string, item_id: string, unit_id: string, quantity: string, notes: string}> */
    public array $lines = [];

    public function mount(Project $project, ?Requisition $requisition = null): void
    {
        $this->authorize('procurement.requests.manage', $project);

        if (! $requisition?->exists) {
            return;
        }

        abort_unless($requisition->project_id === $project->id && $requisition->status->isEditable(), 404);

        $this->requisition = $requisition;
        $this->fill([
            'purpose' => $requisition->purpose,
            'needed_on' => $requisition->needed_on->toDateString(),
            'notes' => (string) $requisition->notes,
            'lines' => array_values($requisition->items->map(fn (RequisitionItem $line): array => [
                'key' => "saved-{$line->id}",
                'item_id' => (string) $line->item_id,
                'unit_id' => (string) $line->unit_id,
                'quantity' => IndonesianNumber::format($line->quantity),
                'notes' => (string) $line->notes,
            ])->all()),
        ]);
    }

    public function save(SaveRequisition $save, bool $submit = false): void
    {
        $data = $this->validate([
            'purpose' => ['required', 'string', 'max:200'],
            'needed_on' => ['required', 'date_format:Y-m-d', $this->requisition === null ? 'after_or_equal:today' : 'after:2000-01-01'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.item_id' => ['required', 'integer', 'distinct'],
            'lines.*.unit_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4, exclusiveMin: true)],
            'lines.*.notes' => ['nullable', 'string', 'max:300'],
        ], [
            'lines.required' => 'Pilih paling sedikit satu barang.',
            'needed_on.after_or_equal' => 'Tanggal dibutuhkan tidak bisa sebelum hari ini.',
        ], [
            'purpose' => 'kebutuhan', 'needed_on' => 'tanggal dibutuhkan', 'notes' => 'catatan', 'lines' => 'barang',
            'lines.*.item_id' => 'barang', 'lines.*.unit_id' => 'satuan', 'lines.*.quantity' => 'jumlah', 'lines.*.notes' => 'catatan',
        ]);

        $requisition = $save->handle(auth()->user(), $this->project, $this->requisition, [
            'purpose' => $data['purpose'],
            'needed_on' => $data['needed_on'],
            'notes' => $data['notes'] ?: null,
        ], array_map(fn (array $line): array => [
            'item_id' => (int) $line['item_id'],
            'unit_id' => (int) $line['unit_id'],
            'quantity' => (string) IndonesianNumber::parse($line['quantity']),
            'notes' => $line['notes'] ?: null,
        ], array_values($data['lines'])), $submit);

        session()->flash('toast', $submit ? 'Permintaan diajukan. Penyetuju sudah diberi tahu.' : "{$requisition->number} disimpan, belum diajukan.");
        $this->redirectRoute('procurement.requisitions.show', [$this->project, $requisition]);
    }

    public function render(ItemOptions $catalog): View
    {
        return view('procurement::requisitions.form', [
            'options' => $catalog->all(array_map(intval(...), array_column($this->lines, 'item_id'))),
        ])->title($this->requisition === null ? 'Buat permintaan barang' : "Ubah {$this->requisition->number}");
    }
}
