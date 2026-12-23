<?php

namespace App\Core\Reporting;

enum SheetColumnType
{
    case Text;
    case Date;
    case Quantity;
    case Money;
}
