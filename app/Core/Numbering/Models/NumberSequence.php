<?php

namespace App\Core\Numbering\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $scope
 * @property int $year
 * @property int $last_number
 */
#[Fillable(['code', 'scope', 'year', 'last_number'])]
class NumberSequence extends Model {}
