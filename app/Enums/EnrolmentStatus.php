<?php

declare(strict_types=1);

namespace App\Enums;

enum EnrolmentStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Active = 'active';
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';
}
