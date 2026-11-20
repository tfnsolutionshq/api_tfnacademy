<?php

declare(strict_types=1);

namespace App\Enums;

enum CorporateDeliveryPreference: string
{
    case OnSite = 'on_site';
    case Online = 'online';
    case Either = 'either';
}
