<?php

namespace App\Core\Catalog\Livewire;

use App\Core\Access\AccessControl;
use App\Core\Catalog\Actions\SetItemPrice;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ItemShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Item $item;

    public string $price = '';

    public string $vendor_id = '';

    public string $project_id = '';

    public string $effective_from = '';

    public function mount(): void
    {
        $this->authorize('open-catalog');
        $this->effective_from = today()->toDateString();
    }

    public function savePrice(SetItemPrice $set): void
    {
        $this->authorize('internal-prices.manage');

        $data = $this->validate([
            'price' => ['required', new IndonesianDecimal(exclusiveMin: true)],
            'vendor_id' => ['nullable', Rule::exists('vendors', 'id')],
            'project_id' => ['nullable', Rule::exists('projects', 'id')],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], ['effective_from.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.'],
            ['price' => 'harga', 'effective_from' => 'tanggal mulai berlaku']);

        $set->handle(
            auth()->user(),
            $this->item,
            (string) IndonesianNumber::parse($data['price']),
            Carbon::createFromFormat('!Y-m-d', $data['effective_from']),
            $data['vendor_id'] === '' ? null : Vendor::query()->findOrFail($data['vendor_id']),
            $data['project_id'] === '' ? null : Project::query()->findOrFail($data['project_id']),
        );

        $this->reset('price', 'vendor_id', 'project_id');
        $this->toast('Harga acuan disimpan.');
    }

    public function cancelPrice(int $id, SetItemPrice $set): void
    {
        $set->cancel(auth()->user(), $this->item->prices()->findOrFail($id));

        $this->toast('Harga yang dijadwalkan dibatalkan.');
    }

    public function render(AccessControl $access): View
    {
        $user = auth()->user();
        $canSeePrices = $access->allowsAnywhere($user, 'internal-prices.view');
        $canManagePrices = $access->allows($user, 'internal-prices.manage');
        $prices = $canSeePrices ? $this->visiblePrices($user, $access) : new Collection;

        return view('catalog.item', [
            'canManage' => $access->allows($user, 'catalog.manage'),
            'canSeePrices' => $canSeePrices,
            'canManagePrices' => $canManagePrices,
            'prices' => $prices,
            'currentIds' => $this->currentIds($prices),
            'conversions' => $this->item->conversions()->with('unit')->get(),
            'vendors' => $canManagePrices ? Vendor::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'projects' => $canManagePrices ? Project::query()->orderBy('name')->get(['id', 'name']) : [],
        ])->title($this->item->loadMissing('category', 'unit')->name);
    }

    /**
     * General prices, plus those of projects in which the user may see internal prices.
     *
     * @return Collection<int, ItemPrice>
     */
    private function visiblePrices(User $user, AccessControl $access): Collection
    {
        return $this->item->prices()
            ->with('vendor', 'project')
            ->where(fn (Builder $query) => $query
                ->whereNull('project_id')
                ->orWhereIn('project_id', $access->projectsAllowing($user, 'internal-prices.view')->select('id')))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * For each vendor and project, the newest price that has started.
     *
     * @param  Collection<int, ItemPrice>  $prices
     * @return list<int>
     */
    private function currentIds(Collection $prices): array
    {
        return array_values($prices
            ->reject(fn (ItemPrice $price): bool => $price->isScheduled())
            ->unique(fn (ItemPrice $price): string => "{$price->vendor_id}|{$price->project_id}")
            ->map(fn (ItemPrice $price): int => $price->id)
            ->all());
    }
}
