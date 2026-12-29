<?php

namespace App\Core\System\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The last result of a task that runs without anyone watching.
 *
 * @property int $id
 * @property string $name
 * @property ?Carbon $succeeded_at
 * @property ?Carbon $failed_at
 * @property ?string $message
 */
#[Fillable(['name', 'succeeded_at', 'failed_at', 'message'])]
class SystemTask extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'succeeded_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function hasFailed(): bool
    {
        return $this->failed_at !== null && ($this->succeeded_at === null || $this->failed_at->gt($this->succeeded_at));
    }
}
