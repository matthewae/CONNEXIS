<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Approval\ApprovalAuthority;
use App\Core\Approval\ApprovalStatus;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Procurement\Actions\ChangeRequisition;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionFulfilment;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\Queries\RequisitionProgress;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class RequisitionShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public Requisition $requisition;

    /** @var array<int, string> per line, in the unit of the request */
    public array $approved = [];

    public string $close_reason = '';

    public string $cancel_reason = '';

    /** The line that the "close" dialog is about. */
    public ?int $closing = null;

    public function mount(): void
    {
        $this->approved = $this->requisition->items
            ->mapWithKeys(fn (RequisitionItem $line): array => [$line->id => IndonesianNumber::format($line->approved_quantity ?? $line->quantity)])
            ->all();
    }

    public function submitForApproval(ChangeRequisition $change): void
    {
        $change->submit(auth()->user(), $this->requisition);

        $this->reload('Permintaan diajukan. Penyetuju sudah diberi tahu.');
    }

    public function adjust(ChangeRequisition $change): void
    {
        $data = $this->validate(
            ['approved' => ['required', 'array'], 'approved.*' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4)]],
            attributes: ['approved.*' => 'jumlah'],
        );

        $change->adjustQuantities(auth()->user(), $this->requisition, array_map(fn (string $quantity): string => (string) IndonesianNumber::parse($quantity), $data['approved']));

        $this->reload('Jumlah disesuaikan. Permintaan masih menunggu keputusan Anda.');
    }

    public function askToClose(int $lineId): void
    {
        $this->closing = $lineId;
        $this->reset('close_reason');
        $this->resetValidation();
        $this->dispatch('open-dialog', name: 'close-line');
    }

    public function closeLine(ChangeRequisition $change): void
    {
        $data = $this->validate(['close_reason' => ['required', 'string', 'max:300']], attributes: ['close_reason' => 'alasan']);

        $change->closeLine(auth()->user(), $this->requisition, (int) $this->closing, $data['close_reason']);

        $this->reload('Sisa barang ditutup.');
    }

    public function cancel(ChangeRequisition $change): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $change->cancel(auth()->user(), $this->requisition, $data['cancel_reason']);

        $this->reload('Permintaan dibatalkan.');
    }

    public function render(RequisitionProgress $progress, ApprovalAuthority $authority): View
    {
        $user = auth()->user();
        abort_unless($this->requisition->project_id === $this->project->id && $this->requisition->setRelation('project', $this->project)->canBeOpenedBy($user), 404);

        $lines = $this->requisition->items()->with('item.category', 'item.unit', 'unit')->get();
        $states = $progress->of($lines);
        $hasUnordered = $lines->contains(fn (RequisitionItem $line): bool => $line->status === RequisitionItemStatus::Open && $states[$line->id]->remaining()->isPositive());
        $canManage = $user->can('procurement.requests.manage', $this->project);
        $canBuy = $user->can('procurement.orders.manage', $this->project);
        $canSeeOrders = $user->can('procurement.orders.view', $this->project);
        $status = $this->requisition->status;
        $pending = $status === RequisitionStatus::Pending
            ? ApprovalRequest::query()->whereMorphedTo('approvable', $this->requisition)->where('status', ApprovalStatus::Pending)->with('project')->first()
            : null;

        return view('procurement::requisitions.show', [
            'lines' => $lines,
            'progress' => $states,
            'canChange' => $canManage && $status->isEditable(),
            'canAdjust' => $pending !== null && $authority->canDecide($user, $pending),
            'canClose' => ($canManage || $canBuy) && $status->isPurchasable(),
            'canCancel' => $canManage && ($status->isEditable() || $status === RequisitionStatus::Approved),
            'canOrder' => $this->project->status->isOpen() && $canBuy && $user->can('internal-prices.view', $this->project) && $status->isPurchasable() && $hasUnordered,
            'orders' => $canSeeOrders
                ? PurchaseOrder::query()->whereRelation('items.requisitionItem', 'requisition_id', $this->requisition->id)->with('vendor')->latest('id')->get()
                : null,
            'fulfilments' => RequisitionFulfilment::query()->whereIn('requisition_item_id', $lines->modelKeys())->with('source')->orderBy('id')->get()->groupBy(fn (RequisitionFulfilment $fulfilment): string => "{$fulfilment->source_type}-{$fulfilment->source_id}"),
            'isDecided' => ! $status->isEditable() && $status !== RequisitionStatus::Pending,
        ])->title($this->requisition->number);
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('procurement.requisitions.show', [$this->project, $this->requisition]);
    }
}
