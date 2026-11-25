<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Online = 'online';
    case Transfer = 'transfer';
    case Cash = 'cash';
    case ScholarshipFull = 'scholarship_full';
}
