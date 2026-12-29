<?php

namespace App\Modules\Workforce;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Turns the rows that the attendance page sends into changes. The page keeps its rows in the browser,
 * so nothing it sends is trusted. AttendanceWriter checks the workers.
 */
final readonly class AttendanceDayInput
{
    private const MAX_ROWS = 500;

    private const TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    /**
     * @param  list<AttendanceChange>  $changes
     * @param  array<int, string>  $errors  what is wrong, by worker
     */
    private function __construct(public array $changes, public array $errors) {}

    /**
     * @param  array<mixed>  $rows
     *
     * @throws ValidationException when the rows did not come from the page
     */
    public static function read(array $rows): self
    {
        $entry = fn (string $name): array => [
            $name => ['present', 'nullable', 'array:status,in,out,note'],
            "{$name}.status" => ["required_with:{$name}", Rule::enum(AttendanceStatus::class)],
            "{$name}.in" => ['nullable', 'string'],
            "{$name}.out" => ['nullable', 'string'],
            "{$name}.note" => ['nullable', 'string', 'max:200'],
        ];

        $rows = Validator::make(['rows' => $rows], [
            'rows' => ['required', 'array', 'list', 'max:'.self::MAX_ROWS],
            'rows.*.id' => ['required', 'integer', 'distinct'],
            ...$entry('rows.*.before'),
            ...$entry('rows.*.after'),
        ])->validate()['rows'];

        $changes = $errors = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $error = self::timeError($row['after']);

            if ($error !== null) {
                $errors[$id] = $error;
            } else {
                $changes[] = new AttendanceChange($id, self::entry($row['before']), self::entry($row['after']));
            }
        }

        return new self($changes, $errors);
    }

    /**
     * @param  ?array<string, ?string>  $data
     */
    private static function timeError(?array $data): ?string
    {
        $entry = self::entry($data);

        foreach (array_filter([$entry?->checkedInAt, $entry?->checkedOutAt]) as $time) {
            if (preg_match(self::TIME, $time) !== 1) {
                return 'Tulis jam seperti 07.00.';
            }
        }

        return $entry?->checkedInAt !== null && $entry->checkedOutAt !== null && $entry->checkedOutAt <= $entry->checkedInAt
            ? 'Jam pulang harus setelah jam masuk.'
            : null;
    }

    /**
     * People who were not at work have no hours.
     *
     * @param  ?array<string, ?string>  $data
     */
    private static function entry(?array $data): ?AttendanceEntry
    {
        if ($data === null) {
            return null;
        }

        $status = AttendanceStatus::from((string) $data['status']);
        $text = fn (string $key): ?string => trim((string) ($data[$key] ?? '')) ?: null;
        $time = fn (string $key): ?string => $status->isAtWork() && $text($key) !== null ? str_replace('.', ':', $text($key)) : null;

        return new AttendanceEntry($status, $time('in'), $time('out'), $text('note'));
    }
}
