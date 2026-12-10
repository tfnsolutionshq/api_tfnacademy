<?php

declare(strict_types=1);

namespace App\Enums;

enum IntegrationCategory: string
{
    case Payment = 'payment';
    case Video = 'video';
    case Messaging = 'messaging';
    case Email = 'email';
    case Other = 'other';
}
