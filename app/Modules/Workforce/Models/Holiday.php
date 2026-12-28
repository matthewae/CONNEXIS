<?php

namespace App\Modules\Workforce\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A public holiday, or another day on which the company does not normally work.
 *
 * @property int $id
 * @property Carbon $holiday_on
 * @property string $name
 * @property int $created_by
 */
#[Fillable(['holiday_on', 'name', 'created_by'])]
class Holiday extends Model
{
    use RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['holiday_on' => 'date'];
    }

    public function auditLabel(): string
    {
        return "{$this->name}, {$this->holiday_on->translatedFormat('j F Y')}";
    }
}
