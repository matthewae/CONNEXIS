<?php

namespace App\Modules\Workforce;

use Illuminate\Support\Carbon;

/**
 * How far the attendance of one day is.
 */
final readonly class AttendanceWeekDay
{
    /**
     * @param  array<string, int>  $counts  number of workers by status
     * @param  int  $missing  workers on the crew without a record
     * @param  bool  $isOpen  can still be changed directly
     */
    public function __construct(
        public Carbon $date,
        public array $counts,
        public int $missing,
        public bool $isOpen,
    ) {}

    public function count(AttendanceStatus $status): int
    {
        return $this->counts[$status->value] ?? 0;
    }

    public function isRecorded(): bool
    {
        return $this->counts !== [];
    }

    public function isFuture(): bool
    {
        return $this->date->isAfter(today());
    }

    /**
     * Started but not finished, or today and not started. A day off that nobody recorded is not a task.
     */
    public function needsAttention(): bool
    {
        return $this->missing > 0 && ! $this->isFuture() && ($this->isRecorded() || $this->date->isToday());
    }

    /**
     * For example "12 hadir, 1 sakit, 2 belum diisi".
     */
    public function summary(): string
    {
        if ($this->isFuture()) {
            return 'Belum tiba';
        }

        if (! $this->isRecorded()) {
            return $this->missing === 0 ? 'Tidak ada pekerja' : 'Belum diisi';
        }

        $parts = array_map(
            fn (AttendanceStatus $status): string => $this->count($status) === 0 ? '' : $this->count($status).' '.mb_strtolower($status->label()),
            AttendanceStatus::cases(),
        );

        return implode(', ', array_filter([...$parts, $this->missing > 0 ? "{$this->missing} belum diisi" : '']));
    }
}
