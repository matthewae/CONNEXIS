<?php

namespace App\Modules\Workforce;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Draws people so that those who had little overtime are more likely to be chosen.
 *
 * Someone with n recent overtimes has the weight 1 / (1 + n). This is weighted sampling without
 * replacement as described by Efraimidis and Spirakis: everyone gets a random number u, and the order
 * follows u ^ (1 / weight). The same seed and counts always give the same order, so anyone can repeat
 * a stored draw.
 */
final class OvertimeDraw
{
    public const NUMBERS = 1_000_000;

    /**
     * Ten digits, so people can read it out.
     */
    public static function seed(): int
    {
        return random_int(1_000_000_000, 9_999_999_999);
    }

    /**
     * @param  array<int, int>  $recentCounts  by worker
     * @return list<OvertimeTicket> the first ones are chosen, and the others follow as reserves
     */
    public static function run(int $seed, array $recentCounts): array
    {
        $randomizer = new Randomizer(new Xoshiro256StarStar($seed));
        $tickets = [];
        ksort($recentCounts);

        foreach ($recentCounts as $workerId => $recentCount) {
            $tickets[] = new OvertimeTicket($workerId, $recentCount, $randomizer->getInt(1, self::NUMBERS - 1));
        }

        usort($tickets, fn (OvertimeTicket $one, OvertimeTicket $other): int => [$other->score(), $one->recentCount, $one->workerId] <=> [$one->score(), $other->recentCount, $other->workerId]);

        return $tickets;
    }
}
