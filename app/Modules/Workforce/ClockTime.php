<?php

namespace App\Modules\Workforce;

/**
 * Times of one day, stored as "07:00" and written as "07.00".
 */
final class ClockTime
{
    /**
     * Accepts 7, 700, 7:00, and 07.00, or returns null when the text is no time.
     */
    public static function parse(string $text): ?string
    {
        if (preg_match('/^(\d{1,2})(?:[.:]?([0-5]\d))?$/D', trim($text), $parts) !== 1 || (int) $parts[1] > 23) {
            return null;
        }

        return str_pad($parts[1], 2, '0', STR_PAD_LEFT).':'.($parts[2] ?? '00');
    }

    public static function write(string $time): string
    {
        return str_replace(':', '.', $time);
    }

    /**
     * Negative when the second time is earlier.
     */
    public static function minutesBetween(string $from, string $until): int
    {
        $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return $minutes($until) - $minutes($from);
    }

    /**
     * For example "1 jam 30 menit".
     */
    public static function duration(int $minutes): string
    {
        $parts = [intdiv($minutes, 60) > 0 ? intdiv($minutes, 60).' jam' : '', $minutes % 60 > 0 ? ($minutes % 60).' menit' : ''];

        return implode(' ', array_filter($parts)) ?: '0 jam';
    }
}
