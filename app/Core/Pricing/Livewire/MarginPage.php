<?php

namespace App\Core\Pricing\Livewire;

use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Pricing\Actions\SetPricingRule;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Pricing\PricingRules;
use App\Core\Pricing\PricingTarget;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Margins of the company, or of one project when it is opened from that project.
 */
class MarginPage extends Component
{
    use ShowsBusinessRules;

    /** Cost used in the worked example of the form. */
    private const EXAMPLE_COST = '100000';

    #[Locked]
    public ?Project $project = null;

    /** The target when it is fixed, as "module:material", "category:3", or "item:8". */
    #[Locked]
    public string $editing = '';

    public string $target = '';

    public string $method = PricingMethod::Percentage->value;

    public string $value = '';

    public string $effective_from = '';

    public bool $confirmed = false;

    public function mount(?Project $project = null): void
    {
        $this->project = $project?->exists ? $project : null;
    }

    public function edit(PricingRules $rules, ModuleRegistry $modules, string $target = ''): void
    {
        $this->authorize('client-prices.manage', $this->project);
        $this->reset('method', 'value', 'confirmed');
        $this->resetValidation();

        if ($target !== '') {
            abort_if($this->parse($target, $modules) === null, 404);
            $current = $this->currentRules($rules)[$target] ?? null;
            $this->method = $current->method->value ?? PricingMethod::Percentage->value;
            $this->value = $current?->value === null ? '' : IndonesianNumber::format($current->value);
        }

        $this->editing = $target;
        $this->target = $target;
        $this->effective_from = today()->toDateString();
        $this->dispatch('open-dialog', name: 'margin');
    }

    public function save(SetPricingRule $set, ModuleRegistry $modules): void
    {
        $this->authorize('client-prices.manage', $this->project);
        $target = $this->parse($this->editing ?: $this->target, $modules);

        if ($target === null) {
            $this->addError('target', 'Pilih kategori atau barang.');

            return;
        }

        $method = PricingMethod::tryFrom($this->method);
        $allowed = array_map(fn (PricingMethod $option): string => $option->value, $target->methods());

        $this->validate([
            'method' => ['required', 'in:none,'.implode(',', $allowed)],
            'value' => $method === null ? [] : ['required', $method === PricingMethod::Percentage
                ? new IndonesianDecimal(max: '1000', decimals: 4)
                : new IndonesianDecimal],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], [
            'method.in' => 'Harga tetap hanya bisa dipakai untuk satu barang.',
            'effective_from.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['method' => 'cara hitung', 'value' => 'nilai', 'effective_from' => 'tanggal mulai berlaku']);

        if ($this->needsContractCheck() && $method !== null && ! $this->confirmed) {
            $this->addError('confirmed', 'Centang setelah memeriksa kontraknya.');

            return;
        }

        $set->handle(
            auth()->user(),
            $this->project,
            $target,
            $method,
            $method === null ? null : IndonesianNumber::parse($this->value),
            Carbon::createFromFormat('!Y-m-d', $this->effective_from),
        );

        $this->dispatch('close-dialog', name: 'margin');
        $this->toast('Margin disimpan.');
    }

    public function cancel(int $id, SetPricingRule $set): void
    {
        $set->cancel(auth()->user(), PricingRule::query()->where('project_id', $this->project?->id)->findOrFail($id));

        $this->toast('Jadwal perubahan margin dibatalkan.');
    }

    public function render(PricingRules $rules, ModuleRegistry $modules): View
    {
        $this->authorize('client-prices.view', $this->project);

        $own = $rules->of($this->project)->groupBy($this->targetOf(...));
        $canManage = auth()->user()->can('client-prices.manage', $this->project);
        $method = PricingMethod::tryFrom($this->method);
        $value = IndonesianNumber::parse($this->value);

        return view('pricing.margin', [
            'canManage' => $canManage,
            'modules' => $modules->business(),
            'current' => $this->currentRules($rules),
            'inherited' => $this->project !== null && $rules->followsCompany($this->project) ? $this->effective($rules->of(null)) : [],
            'scheduled' => $own->map(fn (Collection $entries): Collection => $entries->filter->isScheduled()->reverse()),
            'special' => $own->reject(fn (Collection $entries, string $target): bool => str_starts_with($target, 'module:'))->map->first(),
            'needsContractCheck' => $this->needsContractCheck(),
            'methods' => $this->editing === '' ? PricingMethod::cases() : ($this->parse($this->editing, $modules)?->methods() ?? []),
            'categories' => $canManage ? ItemCategory::query()->orderBy('name')->get() : [],
            'items' => $canManage ? Item::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']) : [],
            'targetName' => $this->nameOf($this->editing, $modules),
            'example' => $method === null || $value === null ? null : IndonesianNumber::rupiah($method->apply(self::EXAMPLE_COST, $value)),
        ])->title($this->project === null ? 'Margin' : 'Margin proyek');
    }

    private function needsContractCheck(): bool
    {
        return $this->project !== null && ! app(PricingRules::class)->followsCompany($this->project);
    }

    private function parse(string $target, ModuleRegistry $modules): ?PricingTarget
    {
        [$type, $id] = [...explode(':', $target, 2), ''];

        return match ($type) {
            'module' => isset($modules->business()[$id]) ? PricingTarget::module($id) : null,
            'category' => ($category = ItemCategory::query()->find($id)) === null ? null : PricingTarget::category($category),
            'item' => ($item = Item::query()->find($id)) === null ? null : PricingTarget::item($item),
            default => null,
        };
    }

    private function nameOf(string $target, ModuleRegistry $modules): string
    {
        $parsed = $target === '' ? null : $this->parse($target, $modules);

        return match (true) {
            $parsed === null => '',
            $parsed->module !== null => $modules->get($parsed->module)->name(),
            $parsed->categoryId !== null => 'Kategori '.ItemCategory::query()->findOrFail($parsed->categoryId)->name,
            default => Item::query()->findOrFail($parsed->itemId)->name,
        };
    }

    private function targetOf(PricingRule $rule): string
    {
        return match (true) {
            $rule->item_id !== null => "item:{$rule->item_id}",
            $rule->item_category_id !== null => "category:{$rule->item_category_id}",
            default => "module:{$rule->module}",
        };
    }

    /**
     * @return array<string, PricingRule>
     */
    private function currentRules(PricingRules $rules): array
    {
        return $this->effective($rules->of($this->project));
    }

    /**
     * The newest rule of each target that has started.
     *
     * @param  Collection<int, PricingRule>  $rules
     * @return array<string, PricingRule>
     */
    private function effective(Collection $rules): array
    {
        return $rules->reject->isScheduled()->unique($this->targetOf(...))->keyBy($this->targetOf(...))->all();
    }
}
