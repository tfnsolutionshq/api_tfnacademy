<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Actions\Admin\Finance\ListPayments;
use App\Enums\DataExportStatus;
use App\Models\DataExport;
use App\Models\MediaAsset;
use App\Models\Payment;
use App\Support\ListQuery\ListQuery;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Writes the payments CSV to private storage.
 */
final class GeneratePaymentsExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    private const HEADINGS = [
        'Reference', 'Date', 'Student', 'Email', 'Programme', 'Cohort', 'Method', 'Status',
        'Base fee (NGN)', 'Scholarship (NGN)', 'Discount (NGN)', 'Amount (NGN)', 'Code', 'Narration', 'Paid at',
    ];

    public function __construct(
        public readonly string $exportId,
    ) {}

    public function handle(ListPayments $payments): void
    {
        $export = DataExport::query()->find($this->exportId);

        if ($export === null || $export->status === DataExportStatus::Completed) {
            return;
        }

        $query = $payments->query();
        ListQuery::apply($query, Request::create('/', 'GET', $export->parameters ?? []), $payments->definition());

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('Unable to open a temporary file for the export.');
        }

        fputcsv($stream, self::HEADINGS, escape: '');
        $rows = 0;

        foreach ($query->lazy(500) as $payment) {
            fputcsv($stream, $this->row($payment), escape: '');
            $rows++;
        }

        rewind($stream);
        $contents = (string) stream_get_contents($stream);
        fclose($stream);

        $disk = (string) config('tfn.private_media_disk', 'local');
        $path = 'exports/'.Str::uuid()->toString().'.csv';

        if (! Storage::disk($disk)->put($path, $contents, ['visibility' => 'private'])) {
            throw new RuntimeException('Failed to store the export.');
        }

        $media = MediaAsset::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => 'payments-'.now('UTC')->format('Y-m-d-His').'.csv',
            'mime_type' => 'text/csv',
            'size_bytes' => strlen($contents),
            'collection' => DataExport::COLLECTION,
            'uploaded_by' => $export->requested_by,
        ]);

        $export->update([
            'status' => DataExportStatus::Completed,
            'row_count' => $rows,
            'media_asset_id' => $media->id,
            'completed_at' => now('UTC'),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        DataExport::query()->find($this->exportId)?->update(['status' => DataExportStatus::Failed]);
    }

    /**
     * @return list<string>
     */
    private function row(Payment $payment): array
    {
        $application = $payment->application;
        $lines = collect($payment->discount_lines ?? []);
        $scholarshipKobo = (int) $lines->where('type', 'scholarship')->sum('amount_kobo');
        $naira = static fn (int $kobo): string => Money::fromKobo($kobo)->nairaString();

        return array_map($this->safeCell(...), [
            $payment->reference,
            (string) $payment->created_at?->toIso8601String(),
            (string) $application?->name,
            (string) $application?->email,
            (string) $application?->programme?->name,
            (string) $application?->cohort?->name,
            $payment->method->value,
            $payment->status->value,
            $payment->base_fee_kobo !== null ? $naira($payment->base_fee_kobo) : '',
            $naira($scholarshipKobo),
            $naira($payment->discount_kobo),
            $naira($payment->amount_due_kobo),
            (string) ($payment->promoCode->code ?? $lines->firstWhere('type', 'scholarship')['code'] ?? ''),
            (string) $payment->narration,
            (string) $payment->paid_at?->toIso8601String(),
        ]);
    }

    /**
     * Stops applicant-supplied text being run as a spreadsheet formula.
     */
    private function safeCell(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
