<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditCategory: string
{
    case Auth = 'auth';
    case Data = 'data';
    case Security = 'security';
    case Payment = 'payment';
}
