<?php

namespace App\Core\Costing;

/**
 * How a cost is written that is not counted in the unit of an item, for example "Molen beton, hari".
 * Clients read it too, so it never says who owns the equipment or what somebody earns.
 */
final class CostLabel
{
    public static function of(string $name, string $unit): string
    {
        return "{$name}, {$unit}";
    }

    /**
     * @return array{name: string, unit: string}
     */
    public static function split(string $label): array
    {
        $end = strrpos($label, ', ');

        return $end === false ? ['name' => $label, 'unit' => ''] : ['name' => substr($label, 0, $end), 'unit' => substr($label, $end + 2)];
    }
}
