<?php

declare(strict_types=1);

namespace App\Actions\Certificates;

use App\Models\Certificate;

/**
 * Looks up a certificate by number (case-insensitive and trimmed) for public verification.
 */
final class VerifyCertificate
{
    public function handle(string $number): ?Certificate
    {
        $normalized = strtoupper(trim($number));

        if ($normalized === '') {
            return null;
        }

        return Certificate::query()
            ->with('programme')
            ->where('number', $normalized)
            ->first();
    }
}
