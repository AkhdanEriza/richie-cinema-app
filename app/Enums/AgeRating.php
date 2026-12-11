<?php

declare(strict_types=1);

namespace App\Enums;

enum AgeRating: string
{
    case Su = 'SU';
    case ThirteenPlus = '13+';
    case SeventeenPlus = '17+';
    case TwentyOnePlus = '21+';
}
