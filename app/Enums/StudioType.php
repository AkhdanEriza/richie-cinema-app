<?php

declare(strict_types=1);

namespace App\Enums;

enum StudioType: string
{
    case Regular = 'regular';
    case Premier = 'premier';
    case LargeScreen = 'large_screen';
}
