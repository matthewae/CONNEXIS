<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Procurement\Actions\ChangePurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class OrderShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public PurchaseOrder $order;

    public string $close_reason = '';

    public string $cancel_reason = '';

    public function submitForApproval(ChangePurchaseOrder $change): void
    {
        $change->submit(auth()->user(), $this->order);

        $this->reload('PO diajukan. Penyetuju sudah diberi tahu.');
    }

    public function close(ChangePurchaseOrder $change): void
    {
        $data = $this->validate(['close_reason' => ['required', 'string', 'max:300']], attributes: ['close_reason' => 'alasan']);

        $change->close(auth()->user(), $this->order, $data['close_reason']);

        $this->reload('PO ditutup. Sisa barangnya bisa dipesan lagi.');
    }

    public function cancel(ChangePurchaseOrder $change): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $change->cancel(auth()->user(), $this->order, $data['cancel_reason']);

        $this->reload('PO dibatalkan. Barangnya bisa dipesan lagi.');
    }

    public function render(CompanyProfile $company): View
    {
        $user = auth()->user();
        abort_unless($this->order->project_id === $this->project->id && $this->order->setRelation('project', $this->project)->canBeOpenedBy($user), 404);

        $canManage = $user->can('procurement.orders.manage', $this->project);
        $canSeePrices = $user->can('internal-prices.view', $this->project);
        $status = $this->order->status;
        $isOrder = $this->order->type === PurchaseOrderType::Order;

        return view('procurement::orders.show', [
            'lines' => $this->order->items()->with('item', 'unit', 'item.unit', 'requisitionItem.requisition')->get(),
            'canSeePrices' => $canSeePrices,
            'canChange' => $canManage && $canSeePrices && $isOrder && $status->isEditable(),
            'canClose' => $canManage && $status === PurchaseOrderStatus::PartiallyReceived,
            'canCancel' => $canManage && $isOrder && ($status->isEditable() || $status === PurchaseOrderStatus::Approved),
            'canPrint' => $canSeePrices && $isOrder && $status->isIssued() && $user->can('procurement.orders.export', $this->project),
            'receipts' => $this->order->receipts()->get(),
            'canReceive' => $status->isReceivable() && $user->can('inventory.manage', $this->project),
            'isCompanyUnnamed' => $company->name() === '',
            'isOrder' => $isOrder,
        ])->title($this->order->number);
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('procurement.orders.show', [$this->project, $this->order]);
    }
}
