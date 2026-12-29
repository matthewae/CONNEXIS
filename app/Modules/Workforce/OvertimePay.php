<?php

namespace App\Modules\Workforce;

/**
 * How overtime is paid, as chosen in the settings.
 */
enum OvertimePay: string
{
    /** A multiple of the wage per hour, higher after the first hour. */
    case Multiplied = 'multiplied';

    /** The same amount for every hour and every worker. */
    case Fixed = 'fixed';
}
