<?php

namespace App\Modules\Procurement\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Procurement\Actions\CancelGoodsReceipt;
use App\Modules\Procurement\Actions\SaveGoodsReceipt;
use App\Modules\Procurement\GoodsReceiptStatus;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\PurchaseOrderType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReceiptShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public GoodsReceipt $receipt;

    public string $cancel_reason = '';

    public function finalize(SaveGoodsReceipt $save): void
    {
        $save->finalize(auth()->user(), $this->receipt);

        $this->reload("Penerimaan difinalkan. {$this->receipt->arrivalNote()}");
    }

    public function discard(SaveGoodsReceipt $save): void
    {
        $save->discard(auth()->user(), $this->receipt);

        $this->reload('Penerimaan dibatalkan.');
    }

    public function cancel(CancelGoodsReceipt $cancel): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $cancel->handle(auth()->user(), $this->receipt, $data['cancel_reason']);

        $this->reload('Penerimaan dibatalkan. Stok dan daftar alat sudah disesuaikan.');
    }

    public function render(Settings $settings, WarehouseDirectory $warehouses): View
    {
        $user = auth()->user();
        abort_unless($this->receipt->project_id === $this->project->id && $this->receipt->setRelation('project', $this->project)->canBeOpenedBy($user), 404);

        $this->receipt->load('order.vendor', 'author');
        $isDraft = $this->receipt->status === GoodsReceiptStatus::Draft;
        $canManage = $user->can('inventory.manage', $this->project);

        return view('procurement::receipts.show', [
            'lines' => $this->receipt->items()->with('item.unit', 'orderItem.unit')->get(),
            'hasUnits' => $this->receipt->bringsUnits(),
            'warehouse' => $warehouses->name($this->receipt->warehouse_id),
            'canOpenOrder' => $user->can('procurement.orders.view', $this->project),
            'canSeePrices' => $user->can('internal-prices.view', $this->project) && $this->receipt->status === GoodsReceiptStatus::Final,
            'canFinalize' => $isDraft && $canManage && $this->receipt->order->status->isReceivable(),
            'canDiscard' => $isDraft && $canManage,
            'canCancel' => $this->receipt->status === GoodsReceiptStatus::Final && $user->can('inventory.approve', $this->project),
            'isDirect' => $this->receipt->order->type === PurchaseOrderType::Direct,
            'lacksReceipt' => $isDraft && $settings->get('procurement.receipt.required') && ! $this->receipt->hasPurchaseReceipt(),
        ])->title($this->receipt->number);
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('procurement.receipts.show', [$this->project, $this->receipt]);
    }
}
