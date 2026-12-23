<?php

namespace App\Modules\Inventory\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Inventory\Actions\CancelStockDocument;
use App\Modules\Inventory\Actions\RecordReturn;
use App\Modules\Inventory\Contracts\MovementType;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\ReturnableLines;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class DocumentShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public StockDocument $document;

    public string $cancel_reason = '';

    public string $returned_on = '';

    public string $return_reason = '';

    /** @var array<int, string> per line of the issue */
    public array $returned = [];

    public function mount(): void
    {
        $this->returned_on = today()->toDateString();
    }

    public function takeBack(RecordReturn $record): void
    {
        $data = $this->validate([
            'returned_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'return_reason' => ['nullable', 'string', 'max:200'],
            'returned' => ['array'],
            'returned.*' => ['nullable', new IndonesianDecimal(max: '9999999', decimals: 4)],
        ], ['returned_on.before_or_equal' => 'Tanggalnya tidak bisa setelah hari ini.'], ['returned_on' => 'tanggal', 'return_reason' => 'keterangan', 'returned.*' => 'jumlah']);

        $return = $record->handle(
            auth()->user(),
            $this->document,
            $data['returned_on'],
            array_map(fn (string $text): string => (string) IndonesianNumber::parse($text), array_filter($data['returned'], fn (?string $text): bool => trim((string) $text) !== '')),
            $data['return_reason'] ?: null,
        );

        $this->open($return, "Barang kembali dicatat sebagai {$return->number}. Stok sudah bertambah.");
    }

    public function cancel(CancelStockDocument $cancel): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $cancel->handle(auth()->user(), $this->document, $data['cancel_reason']);

        $this->open($this->document, 'Transaksi dibatalkan. Stoknya sudah dikembalikan seperti semula.');
    }

    public function render(ReturnableLines $returnable): View
    {
        $user = auth()->user();
        $document = $this->document->setRelation('project', $this->project);
        abort_unless($document->project_id === $this->project->id && $document->canBeOpenedBy($user), 404);

        $document->load('items.item.unit', 'items.unit', 'warehouse', 'destination', 'issue', 'returns', 'author');
        $isIssue = $document->type === StockDocumentType::Issue;
        $isRecorded = $document->status === StockDocumentStatus::Recorded;
        $remaining = $isIssue ? $returnable->of($document) : [];

        return view('inventory::documents.show', [
            'isIssue' => $isIssue,
            'isCount' => $document->type === StockDocumentType::Adjustment,
            'remaining' => $remaining,
            'values' => $user->can('internal-prices.view', $this->project) && $document->status !== StockDocumentStatus::Pending ? $this->values($document) : [],
            'canTakeBack' => $isIssue && $isRecorded && $user->can('inventory.manage', $this->project)
                && collect($remaining)->contains(fn (BigDecimal $quantity): bool => $quantity->isPositive()),
            'canCancel' => $isRecorded && $user->can('inventory.approve', $this->project),
        ])->title($document->number);
    }

    /**
     * @return array<int, string> internal cost per item
     */
    private function values(StockDocument $document): array
    {
        return StockMovement::query()
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->id)
            ->whereNotIn('type', [MovementType::Reversal, MovementType::TransferIn])
            ->pluck('value', 'item_id')
            ->all();
    }

    private function open(StockDocument $document, string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('inventory.documents.show', [$this->project, $document]);
    }
}
