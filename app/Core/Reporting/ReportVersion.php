<?php

namespace App\Core\Reporting;

/**
 * Who a report is for. Both versions show the same volumes and dates. Only the internal one shows
 * costs, vendors, and margins.
 */
enum ReportVersion: string
{
    case Internal = 'internal';
    case External = 'eksternal';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Internal',
            self::External => 'Eksternal',
        };
    }

    /**
     * Start of every file name, so that the version is visible before the file is opened or sent.
     */
    public function filePrefix(): string
    {
        return match ($this) {
            self::Internal => 'INTERNAL',
            self::External => 'EKSTERNAL',
        };
    }
}
