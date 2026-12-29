<?php

namespace App\Modules\Logistics\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of transport, for example "Buang tanah". Clients read it in their recap.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 */
#[Fillable(['name', 'is_active'])]
class TransportType extends Model
{
    use RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<TransportOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(TransportOrder::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
