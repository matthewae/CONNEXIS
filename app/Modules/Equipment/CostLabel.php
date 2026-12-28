<?php

namespace App\Modules\Equipment;

/**
 * How equipment is written in the costs of a project, for example "Molen beton, hari". Clients read it
 * too, so it never says who owns the equipment.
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
