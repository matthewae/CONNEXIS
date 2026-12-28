<?php

namespace App\Modules\Workforce;

/**
 * What is recorded about one worker on one day. Times are "07:00".
 */
final readonly class AttendanceEntry
{
    public function __construct(
        public AttendanceStatus $status,
        public ?string $checkedInAt = null,
        public ?string $checkedOutAt = null,
        public ?string $note = null,
    ) {}

    /**
     * @param  array{status: string, in: ?string, out: ?string, note: ?string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(AttendanceStatus::from($data['status']), $data['in'], $data['out'], $data['note']);
    }

    /**
     * @return array{status: string, in: ?string, out: ?string, note: ?string}
     */
    public function toArray(): array
    {
        return ['status' => $this->status->value, 'in' => $this->checkedInAt, 'out' => $this->checkedOutAt, 'note' => $this->note];
    }

    public function equals(?self $other): bool
    {
        return $other !== null && $this->toArray() === $other->toArray();
    }

    /**
     * Why someone with this record cannot stay for overtime, or null when they can. Overtime comes after
     * a whole day of work.
     *
     * @param  float  $elsewhere  the part of the day that was spent on other projects
     * @param  string  $workEnds  end of the normal working hours
     */
    public function overtimeProblem(float $elsewhere, string $workEnds): ?string
    {
        return match (true) {
            ! $this->status->isAtWork() => $this->status->label(),
            (float) $this->status->dayFraction() + $elsewhere < 1 => 'Hadir setengah hari',
            $this->checkedOutAt !== null && $this->checkedOutAt < $workEnds => 'Pulang '.ClockTime::write($this->checkedOutAt),
            default => null,
        };
    }

    /**
     * For example "Hadir, 07.00 sampai 17.00 (lembur dibayar terpisah)".
     */
    public function describe(): string
    {
        return $this->status->label()
            .($this->hours() === '' ? '' : ", {$this->hours()}")
            .($this->note === null ? '' : " ({$this->note})");
    }

    public function hours(): string
    {
        $hours = match (true) {
            $this->checkedInAt !== null && $this->checkedOutAt !== null => "{$this->checkedInAt} sampai {$this->checkedOutAt}",
            $this->checkedInAt !== null => "masuk {$this->checkedInAt}",
            $this->checkedOutAt !== null => "pulang {$this->checkedOutAt}",
            default => '',
        };

        return str_replace(':', '.', $hours);
    }
}
