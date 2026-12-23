<?php

namespace App\Core\Pricing;

use App\Core\Catalog\Models\Item;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Project;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the margin that applies on a date.
 *
 * The most specific rule wins: project and item, project and category, project and module, then the
 * same three for the company. No rule means that there is no client price yet, never a margin of zero.
 */
final class PricingRules
{
    public function resolve(?Project $project, string $module, ?Item $item = null, ?DateTimeInterface $on = null): ?PricingRule
    {
        $targets = [
            ...$item === null ? [] : [['item_id', $item->id], ['item_category_id', $item->item_category_id]],
            ['module', $module],
        ];

        foreach ($this->scopes($project) as $projectId) {
            foreach ($targets as [$column, $value]) {
                $rule = $this->latest(PricingRule::query()->where('project_id', $projectId)->where($column, $value), $on);

                if ($rule?->method !== null) {
                    return $rule;
                }
            }
        }

        return null;
    }

    /**
     * On self-managed government work a company margin never applies by itself. Someone with
     * permission must set it for that project after checking the contract.
     */
    public function followsCompany(Project $project): bool
    {
        return $project->contract_context !== ContractContext::GovernmentSelfManaged;
    }

    /**
     * Rules of exactly one scope, newest first.
     *
     * @return Collection<int, PricingRule>
     */
    public function of(?Project $project): Collection
    {
        return PricingRule::query()
            ->where('project_id', $project?->id)
            ->with('item', 'category')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return list<?int>
     */
    private function scopes(?Project $project): array
    {
        return match (true) {
            $project === null => [null],
            $this->followsCompany($project) => [$project->id, null],
            default => [$project->id],
        };
    }

    /**
     * @param  Builder<PricingRule>  $query
     */
    private function latest(Builder $query, ?DateTimeInterface $on): ?PricingRule
    {
        return $query->whereDate('effective_from', '<=', ($on ?? today())->format('Y-m-d'))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}
