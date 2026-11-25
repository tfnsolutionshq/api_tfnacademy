<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The website page where anyone can check a certificate. Null until configured, so no broken link is ever sent.
 */
final class CertificateVerifyUrl
{
    public static function for(string $number): ?string
    {
        $template = trim((string) config('tfn.certificate_verify_url'));

        return $template !== '' ? str_replace('{number}', rawurlencode($number), $template) : null;
    }
}
