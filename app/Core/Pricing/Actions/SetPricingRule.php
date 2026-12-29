<?php

namespace App\Core\Pricing\Actions;

use App\Core\Access\AccessControl;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Pricing\PricingTarget;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class SetPricingRule
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * Store a margin from a date. Without a method the broader rule applies again from that date.
     */
    public function handle(User $actor, ?Project $project, PricingTarget $target, ?PricingMethod $method, ?string $value, CarbonInterface $from): PricingRule
    {
        $this->ensureAllowed($actor, $project);

        if ($method !== null && ! in_array($method, $target->methods(), true)) {
            throw new BusinessRuleViolation('Harga tetap hanya bisa dipakai untuk satu barang.');
        }

        return DB::transaction(function () use ($actor, $project, $target, $method, $value, $from): PricingRule {
            $scope = ['project_id' => $project?->id, ...$target->columns()];
            $rule = PricingRule::query()->where($scope)->whereDate('effective_from', $from)->lockForUpdate()->first()
                ?? new PricingRule([...$scope, 'effective_from' => $from->toDateString()]);
            $rule->fill(['method' => $method, 'value' => $method === null ? null : $value, 'created_by' => $actor->id])->save();

            return $rule;
        });
    }

    public function cancel(User $actor, PricingRule $rule): void
    {
        $this->ensureAllowed($actor, $rule->loadMissing('project')->project);

        if (! $rule->isScheduled()) {
            throw new BusinessRuleViolation('Margin yang sudah berlaku tidak bisa dihapus. Atur margin baru sebagai gantinya.');
        }

        $rule->delete();
    }

    private function ensureAllowed(User $actor, ?Project $project): void
    {
        if (! $this->access->allows($actor, 'client-prices.manage', $project)) {
            throw new AuthorizationException;
        }
    }
}
