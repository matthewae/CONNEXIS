<?php

namespace App\Modules\Workforce;

/**
 * Decides the working hours of a worker. Reports for clients list only external workers.
 */
enum WorkerClass: string
{
    case Internal = 'internal';
    case External = 'external';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Internal',
            self::External => 'Eksternal',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Internal => 'Pekerja tetap di operasional perusahaan.',
            self::External => 'Pekerja yang dipakai untuk pekerjaan proyek tertentu.',
        };
    }

    /**
     * Key of the setting with the working hours.
     */
    public function hoursSetting(): string
    {
        return "workforce.hours.{$this->value}";
    }
}
