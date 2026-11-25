<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Models\Certificate;
use App\Models\CertificateSequence;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Hands out TFN-CERT-0001, 0002, ... Must run inside the transaction that creates the certificate:
 * the counter row stays locked until commit, and a rolled-back issue leaves no gap.
 */
final class NextCertificateNumber
{
    private const PREFIX = 'TFN-CERT-';

    public function handle(): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Certificate numbers must be taken inside a transaction.');
        }

        $sequence = CertificateSequence::query()->where('name', 'certificate')->lockForUpdate()->firstOrFail();

        // First use: continue after whatever was issued before this counter existed.
        $last = $sequence->last_number > 0 ? $sequence->last_number : $this->highestExisting();

        // Skips numbers added outside this counter (seeds, imports).
        do {
            $number = self::PREFIX.str_pad((string) ++$last, 4, '0', STR_PAD_LEFT);
        } while (Certificate::withTrashed()->where('number', $number)->exists());

        $sequence->update(['last_number' => $last]);

        return $number;
    }

    private function highestExisting(): int
    {
        return (int) Certificate::withTrashed()
            ->where('number', 'like', self::PREFIX.'%')
            ->pluck('number')
            ->map(static fn (string $number): int => (int) substr($number, strlen(self::PREFIX)))
            ->max();
    }
}
