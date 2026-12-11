<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentStatus: string
{
    case Initiated = 'initiated';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Expired = 'expired';
}
