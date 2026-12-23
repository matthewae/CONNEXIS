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
