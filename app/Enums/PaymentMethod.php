<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Qris = 'qris';
    case Ewallet = 'ewallet';
    case VirtualAccount = 'virtual_account';
}
