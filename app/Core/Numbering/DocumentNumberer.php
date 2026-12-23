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

            NumberSequence::query()->insertOrIgnore([...$key, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);

            $sequence = NumberSequence::query()->where($key)->lockForUpdate()->firstOrFail();
            $sequence->increment('last_number');

            return $sequence->last_number;
        });
    }
}
