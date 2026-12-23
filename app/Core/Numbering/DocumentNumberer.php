<?php

namespace App\Core\Numbering;

use App\Core\Numbering\Models\NumberSequence;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Hands out document numbers without duplicates or gaps.
 *
 * Call it inside the transaction that stores the document. The sequence stays locked until that
 * transaction ends, and a failed document gives its number back.
 */
final class DocumentNumberer
{
    private const ROMAN_MONTHS = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  string  $code  short document type, for example "PO"
     */
    public function next(string $code, Project $project, CarbonInterface $date): string
    {
        $number = $this->advance($code, "project:{$project->id}", $date->year);

        return strtr($this->settings->get('numbering.format', on: $date), [
            '{URUT}' => str_pad((string) $number, 3, '0', STR_PAD_LEFT),
            '{JENIS}' => $code,
            '{PROYEK}' => $project->code,
            '{BULAN}' => self::ROMAN_MONTHS[$date->month],
            '{TAHUN}' => (string) $date->year,
        ]);
    }

    /**
     * A code for a company record that is not tied to a project or a year, for example "MAT-0001".
     */
    public function nextCode(string $prefix): string
    {
        return $prefix.'-'.str_pad((string) $this->advance($prefix, 'company', 0), 4, '0', STR_PAD_LEFT);
    }

    private function advance(string $code, string $scope, int $year): int
    {
        return DB::transaction(function () use ($code, $scope, $year): int {
            $key = ['code' => $code, 'scope' => $scope, 'year' => $year];

            // Inserting over an existing row takes a weaker lock first, and then two people block each other.
            if (NumberSequence::query()->where($key)->doesntExist()) {
                NumberSequence::query()->upsert([[...$key, 'last_number' => 0]], array_keys($key), ['updated_at']);
            }

            NumberSequence::query()->where($key)->increment('last_number');

            return (int) NumberSequence::query()->where($key)->value('last_number');
        });
    }
}
