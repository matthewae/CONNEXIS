<?php

namespace App\Core\Settings;

/**
 * A business rule that the company can change without changing the code.
 *
 * Core and every module declare their own settings. The default applies until someone changes it.
 */
final readonly class SettingDefinition
{
    /**
     * @param  array<int|string, string>  $options  choices for SettingType::Choice
     * @param  list<mixed>  $rules  extra validation for SettingType::Text
     * @param  bool  $perProject  whether a project may deviate from the company value
     * @param  int|null  $warnAbove  a larger value needs an extra confirmation, explained by $warning
     */
    public function __construct(
        public string $key,
        public string $group,
        public string $label,
        public SettingType $type,
        public mixed $default,
        public ?string $hint = null,
        public bool $perProject = false,
        public int $min = 0,
        public int $max = 100,
        public string $unit = '',
        public array $options = [],
        public array $rules = [],
        public ?int $warnAbove = null,
        public ?string $warning = null,
    ) {}

    public function format(mixed $value): string
    {
        return $this->type->format($this, $value);
    }

    public function needsConfirmation(mixed $value): bool
    {
        return $this->warnAbove !== null && is_numeric($value) && $value > $this->warnAbove;
    }
}
