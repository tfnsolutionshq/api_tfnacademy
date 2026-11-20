<?php

declare(strict_types=1);

namespace App\Enums;

enum CertificateStatus: string
{
    case Valid = 'valid';
    case Revoked = 'revoked';
}
