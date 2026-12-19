<?php

declare(strict_types=1);

namespace App\Enums;

enum SeatState: string
{
    case Available = 'available';
    case Held = 'held';
    case Sold = 'sold';
    case Unavailable = 'unavailable';
    case Mine = 'mine';
}
