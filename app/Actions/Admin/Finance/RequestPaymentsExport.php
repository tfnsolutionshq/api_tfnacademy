<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\DataExportStatus;
use App\Jobs\Admin\GeneratePaymentsExport;
use App\Models\DataExport;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\Request;

/**
 * Queues a CSV of payments using the same search, filters and sort as the payments list.
 */
final class RequestPaymentsExport
{
    public function __construct(
        private readonly ListPayments $payments,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $criteria  `q`, `filter` and `sort`
     */
    public function handle(User $actor, array $criteria): DataExport
    {
        // Rejects unlisted filters and sorts now, rather than failing later in the queue.
        ListQuery::apply($this->payments->query(), Request::create('/', 'GET', $criteria), $this->payments->definition());

        $export = DataExport::query()->create([
            'type' => DataExport::TYPE_PAYMENTS,
            'status' => DataExportStatus::Pending,
            'parameters' => $criteria,
            'requested_by' => $actor->id,
        ]);

        $this->audit->record(
            actor: $actor,
            action: 'payment.exported',
            target: $export,
            metadata: ['criteria' => $criteria],
            text: 'Requested a payments export',
        );

        GeneratePaymentsExport::dispatch($export->id);

        return $export->refresh();
    }
}
