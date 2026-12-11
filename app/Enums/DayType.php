<?php

declare(strict_types=1);

namespace App\Enums;

enum DayType: string
{
    case Weekday = 'weekday';
    case Weekend = 'weekend';
}
