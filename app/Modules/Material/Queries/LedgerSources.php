<?php

namespace App\Modules\Material\Queries;

use App\Core\Documents\Attachable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Finds the pages of the transactions behind the rows of the stock book, without knowing which module
 * wrote them. Goods may have come from another project, whose pages this user may not open.
 */
final class LedgerSources
{
    /**
     * @param  array<array-key, object{source_type: string, source_id: int}>  $rows
     * @return array<string, string> url per "type-id"
     */
    public function links(array $rows, User $user): array
    {
        $links = [];

        foreach (collect($rows)->groupBy('source_type') as $type => $group) {
            /** @var class-string<Model>|null $class */
            $class = Relation::getMorphedModel((string) $type);

            if ($class === null) {
                continue;
            }

            foreach ($class::query()->findMany($group->pluck('source_id')->unique()) as $source) {
                if ($source instanceof Attachable && $source->canBeOpenedBy($user)) {
                    $links["{$type}-{$source->getKey()}"] = $source->attachmentUrl();
                }
            }
        }

        return $links;
    }
}
