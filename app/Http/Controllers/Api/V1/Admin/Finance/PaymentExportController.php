<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Finance;

use App\Actions\Admin\Finance\RequestPaymentsExport;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Resources\Admin\Finance\DataExportResource;
use App\Models\DataExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentExportController extends AdminController
{
    /**
     * Queue a payments CSV using the list's `q`, `filter` and `sort`. Requires permission: payments.export.
     */
    public function store(Request $request, RequestPaymentsExport $action): JsonResponse
    {
        $export = $action->handle($this->actor($request), array_filter($request->only(['q', 'filter', 'sort'])));

        return (new DataExportResource($export->load('mediaAsset')))->response()->setStatusCode(202);
    }

    /**
     * Export progress, with a short-lived download link once ready. Requires permission: payments.export.
     */
    public function show(DataExport $export): DataExportResource
    {
        return new DataExportResource($export->load('mediaAsset'));
    }
}
