<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Finance;

use App\Actions\Admin\Finance\ConfirmCash;
use App\Actions\Admin\Finance\ConfirmTransfer;
use App\Actions\Admin\Finance\ListPayments;
use App\Actions\Payments\GeneratePaymentReceiptPdf;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Finance\ConfirmCashRequest;
use App\Http\Requests\Admin\Finance\ConfirmTransferRequest;
use App\Http\Resources\Admin\Finance\PaymentDetailResource;
use App\Http\Resources\Admin\Finance\PaymentResource;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentController extends AdminController
{
    private const RELATIONS = [
        'application.programme', 'application.cohort', 'promoCode', 'confirmedBy', 'collectedBy', 'events.actor',
    ];

    /**
     * List payments. Requires permission: payments.view-any.
     */
    public function index(Request $request, ListPayments $payments): AnonymousResourceCollection
    {
        return $this->paginated($payments->query(), $request, $payments->definition(), PaymentResource::class);
    }

    /**
     * One payment with its history. Requires permission: payments.view.
     */
    public function show(Payment $payment): PaymentDetailResource
    {
        return new PaymentDetailResource($payment->load(self::RELATIONS));
    }

    /**
     * Confirm a bank transfer (safe to repeat). Optional `amount` (naira) and `narration` are checked.
     * Requires permission: payments.confirm-transfer.
     */
    public function confirmTransfer(ConfirmTransferRequest $request, Payment $payment, ConfirmTransfer $action): PaymentDetailResource
    {
        $confirmed = $action->handle($this->actor($request), $payment, $request->amountKobo(), $request->narration());

        return new PaymentDetailResource($confirmed->refresh()->load(self::RELATIONS));
    }

    /**
     * Confirm cash an applicant declared. Amount in naira, optional. Requires permission: payments.record-cash.
     */
    public function confirmCash(ConfirmCashRequest $request, Payment $payment, ConfirmCash $action): PaymentDetailResource
    {
        $confirmed = $action->handle(
            $this->actor($request),
            $payment,
            $request->amountKobo(),
            $request->validated('note'),
            $request->validated('collected_by'),
        );

        return new PaymentDetailResource($confirmed->refresh()->load(self::RELATIONS));
    }

    /**
     * Receipt PDF for a confirmed payment. Requires permission: payments.view-receipt.
     */
    public function receipt(Payment $payment, GeneratePaymentReceiptPdf $generate): Response
    {
        if ($payment->status !== PaymentStatus::Paid) {
            throw new ConflictHttpException('Receipt is only available for confirmed payments.');
        }

        $content = Storage::disk((string) config('filesystems.default', 'local'))->get($generate->handle($payment));

        if (! is_string($content)) {
            throw new NotFoundHttpException('Receipt file could not be found.');
        }

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="tfn-receipt-%s.pdf"', $payment->reference),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
