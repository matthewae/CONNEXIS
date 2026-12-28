<?php

namespace App\Core\Audit;

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\IndonesianNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/**
 * Turns a stored entry into words for the history page.
 */
final readonly class AuditEntry
{
    /** Fields that hold an amount of money. */
    private const AMOUNTS = ['price', 'daily_rate', 'amount', 'repaid_amount', 'wage_total', 'cash_advance_total', 'net_total', 'estimated_total', 'actual_total'];

    public function __construct(public AuditLog $log) {}

    public function who(): string
    {
        return $this->log->user->name ?? __('audit.system');
    }

    public function sentence(): string
    {
        $subject = $this->word('subjects', $this->log->subject_type);

        // Some labels already say what they are, such as "Absensi 4 Januari 2027".
        if (str_starts_with(mb_strtolower((string) $this->log->subject_label), mb_strtolower("{$subject} "))) {
            $subject = '';
        }

        return trim(Lang::has("audit.actions.{$this->log->action}")
            ? __("audit.actions.{$this->log->action}", ['subject' => $subject])
            : "{$this->log->action} {$subject}");
    }

    /**
     * @return list<array{field: string, before: ?string, after: ?string}>
     */
    public function changes(): array
    {
        $before = $this->log->before ?? [];
        $after = $this->log->after ?? [];

        return array_map(fn (string $field): array => [
            'field' => $this->word('fields', $field),
            'before' => array_key_exists($field, $before) ? $this->text($field, $before[$field]) : null,
            'after' => array_key_exists($field, $after) ? $this->text($field, $after[$field]) : null,
        ], array_keys($before + $after));
    }

    private function word(string $group, string $key): string
    {
        return Lang::has("audit.{$group}.{$key}") ? __("audit.{$group}.{$key}") : $key;
    }

    private function text(string $field, mixed $value): string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => __('audit.empty'),
            is_bool($value) => $value ? __('audit.yes') : __('audit.no'),
            is_array($value) => implode(in_array($field, ['attendance', 'overtime_hours', 'loads'], true) ? '; ' : ', ', array_map(strval(...), $value)),
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 => Carbon::parse($value)->translatedFormat('j M Y'),
            is_string($value) && preg_match('/^\d{2}:\d{2}$/', $value) === 1 => str_replace(':', '.', $value),
            is_string($value) && preg_match('/^-?\d+\.\d+$/', $value) === 1 => in_array($field, self::AMOUNTS, true) ? IndonesianNumber::rupiah($value) : IndonesianNumber::format($value),
            default => (string) $value,
        };
    }
}
