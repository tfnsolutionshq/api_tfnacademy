<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Models\Setting;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Generates and persists a private PDF payment receipt for a confirmed paid payment.
 */
final class GeneratePaymentReceiptPdf
{
    private const DIRECTORY = 'payments/receipts';

    public function handle(Payment $payment): string
    {
        $payment->loadMissing(['application.programme', 'application.cohort']);
        $application = $payment->application;

        $disk = (string) config('filesystems.default', 'local');
        if ($payment->receipt_path !== null && Storage::disk($disk)->exists($payment->receipt_path)) {
            return $payment->receipt_path;
        }

        $displayTimezone = (string) config('tfn.display_timezone', 'Africa/Lagos');
        $paidAt = ($payment->paid_at ?? CarbonImmutable::now('UTC'))->setTimezone($displayTimezone);

        $pdf = Pdf::loadView('pdf.receipt', [
            'payment' => $payment,
            'application' => $application,
            'trainingLocation' => Setting::hubAddress(),
            'paidAtFormatted' => $paidAt->format('j M Y, g:i A T'),
            'generatedAt' => CarbonImmutable::now($displayTimezone)->format('j M Y'),
            'feeFormatted' => Money::fromKobo($payment->fee_kobo, $payment->currency)->format(),
            'discountFormatted' => Money::fromKobo($payment->discount_kobo, $payment->currency)->format(),
            'amountPaidFormatted' => Money::fromKobo($payment->amount_due_kobo, $payment->currency)->format(),
        ])->setPaper('a4');

        $path = sprintf('%s/%s.pdf', self::DIRECTORY, Str::uuid()->toString());
        $stored = Storage::disk($disk)->put($path, $pdf->output(), ['visibility' => 'private']);

        if (! $stored) {
            throw new RuntimeException('Failed to store generated payment receipt.');
        }

        $payment->update(['receipt_path' => $path]);

        return $path;
    }
}
