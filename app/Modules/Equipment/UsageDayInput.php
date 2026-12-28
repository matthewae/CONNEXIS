<?php

namespace App\Modules\Equipment;

use App\Core\Support\IndonesianNumber;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Turns the rows that the usage page sends into changes. The page keeps its rows in the browser, so
 * nothing it sends is trusted. RecordUsage checks the units.
 */
final readonly class UsageDayInput
{
    private const MAX_ROWS = 500;

    /**
     * @param  list<UsageChange>  $changes
     * @param  array<int, string>  $errors  what is wrong, by unit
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
            $name => ['present', 'nullable', 'array:state,hours,notes'],
            "{$name}.state" => ["required_with:{$name}", Rule::enum(UsageState::class)],
            "{$name}.hours" => ['nullable', 'string', 'max:10'],
            "{$name}.notes" => ['nullable', 'string', 'max:200'],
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
            $hours = $row['after']['hours'] ?? null;

            if (filled($hours) && ! self::isValid($hours)) {
                $errors[$id] = 'Tulis jam pakai seperti 7,5, paling banyak 24.';
            } else {
                $changes[] = new UsageChange($id, self::entry($row['before']), self::entry($row['after']));
            }
        }

        return new self($changes, $errors);
    }

    private static function isValid(string $hours): bool
    {
        $number = IndonesianNumber::parse($hours);

        return $number !== null && BigDecimal::of($number)->strippedOfTrailingZeros()->getScale() <= 2
            && BigDecimal::of($number)->isPositive() && BigDecimal::of($number)->isLessThanOrEqualTo(24);
    }

    /**
     * Equipment that did not work has no hours.
     *
     * @param  ?array<string, ?string>  $data
     */
    private static function entry(?array $data): ?UsageEntry
    {
        if ($data === null) {
            return null;
        }

        $state = UsageState::from((string) $data['state']);
        $hours = $state->isWorking() && filled($data['hours'] ?? null) ? IndonesianNumber::parse((string) $data['hours']) : null;

        return new UsageEntry($state, $hours, trim((string) ($data['notes'] ?? '')) ?: null);
    }
}
