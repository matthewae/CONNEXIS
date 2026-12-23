<?php

namespace App\Core\Settings;

use App\Core\Support\IndonesianNumber;
use App\Core\Support\Rules\IndonesianDecimal;

/**
 * How a setting is entered, checked, stored, and displayed.
 */
enum SettingType
{
    case Percentage;
    case WholeNumber;
    case Time;
    case TimeRange;
    case Weekday;
    case Choice;
    case YesNo;
    case Text;

    private const TIME = 'regex:/^([01]?\d|2[0-3])[.:][0-5]\d$/';

    /**
     * Rules for the form fields "value", and "until" for a range.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(SettingDefinition $setting): array
    {
        return match ($this) {
            self::Percentage => ['value' => ['required', new IndonesianDecimal((string) $setting->min, (string) $setting->max)]],
            self::WholeNumber => ['value' => ['required', new IndonesianDecimal((string) $setting->min, (string) $setting->max, decimals: 0)]],
            self::Time => ['value' => ['required', self::TIME]],
            self::TimeRange => ['value' => ['required', self::TIME], 'until' => ['required', self::TIME]],
            self::Weekday, self::Choice => ['value' => ['required', 'in:'.implode(',', array_keys($this->options($setting)))]],
            self::YesNo => ['value' => ['required', 'in:0,1']],
            self::Text => ['value' => [$setting->default === '' ? 'nullable' : 'required', 'string', 'max:120', ...$setting->rules]],
        };
    }

    /**
     * Turn checked form fields into the value that is stored.
     */
    public function fromInput(string $value, string $until = ''): mixed
    {
        return match ($this) {
            self::Percentage => IndonesianNumber::parse($value),
            self::WholeNumber => (int) IndonesianNumber::parse($value),
            self::Weekday => (int) $value,
            self::Time => self::time($value),
            self::TimeRange => ['from' => self::time($value), 'until' => self::time($until)],
            self::YesNo => $value === '1',
            self::Choice, self::Text => trim($value),
        };
    }

    /**
     * @return array{string, string}
     */
    public function toInput(mixed $value): array
    {
        return match ($this) {
            self::Percentage, self::WholeNumber => [IndonesianNumber::format($value), ''],
            self::Time => [self::writeTime($value), ''],
            self::TimeRange => [self::writeTime($value['from']), self::writeTime($value['until'])],
            self::YesNo => [$value ? '1' : '0', ''],
            self::Weekday, self::Choice, self::Text => [(string) $value, ''],
        };
    }

    public function format(SettingDefinition $setting, mixed $value): string
    {
        return match ($this) {
            self::Percentage => IndonesianNumber::format($value).'%',
            self::WholeNumber => trim(IndonesianNumber::format($value).' '.$setting->unit),
            self::Time => self::writeTime($value),
            self::TimeRange => self::writeTime($value['from']).' sampai '.self::writeTime($value['until']),
            self::Weekday, self::Choice => $this->options($setting)[$value],
            self::YesNo => $value ? 'Ya' : 'Tidak',
            self::Text => (string) $value === '' ? 'Belum diisi' : (string) $value,
        };
    }

    /**
     * @return array<int|string, string>
     */
    public function options(SettingDefinition $setting): array
    {
        return match ($this) {
            self::Weekday => [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'],
            self::YesNo => ['1' => 'Ya', '0' => 'Tidak'],
            default => $setting->options,
        };
    }

    private static function time(string $text): string
    {
        [$hour, $minute] = preg_split('/[.:]/', trim($text)) ?: ['0', '0'];

        return str_pad($hour, 2, '0', STR_PAD_LEFT).':'.$minute;
    }

    private static function writeTime(string $time): string
    {
        return str_replace(':', '.', $time);
    }
}
