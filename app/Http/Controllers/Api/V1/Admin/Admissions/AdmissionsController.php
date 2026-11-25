<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Admissions;

use App\Actions\Admin\Admissions\AllocateToCohort;
use App\Actions\Admin\Admissions\ConfirmTransferPayment;
use App\Actions\Admin\Admissions\ReassignCohort;
use App\Actions\Admin\Admissions\RecordCashPayment;
use App\Actions\Admin\Admissions\RenewHold;
use App\Actions\Admin\Admissions\SendPaymentReminder;
use App\Enums\ApplicationStatus;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Admissions\AllocateToCohortRequest;
use App\Http\Requests\Admin\Admissions\RecordCashPaymentRequest;
use App\Http\Resources\Admin\Admissions\ApplicationListResource;
use App\Models\Application;
use App\Models\Cohort;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdmissionsController extends AdminController
{
    private function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'email', 'reference'],
            filters: [
                'status' => Filter::exact('status'),
                'programme_id' => Filter::exact('programme_id'),
                'cohort_id' => Filter::exact('cohort_id'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'submitted_at' => 'submitted_at',
                'name' => 'name',
            ],
            defaultSort: '-created_at',
        );
    }

    /**
     * Applications awaiting payment (status: awaiting_payment).
     * Requires permission: applications.view-any.
     */
    public function awaitingPayment(Request $request): AnonymousResourceCollection
    {
        $query = Application::query()
            ->with(['programme', 'cohort', 'payments', 'scholarship'])
            ->where('status', ApplicationStatus::AwaitingPayment->value)
            ->whereNotNull('submitted_at');

        return $this->paginated($query, $request, $this->definition(), ApplicationListResource::class);
    }

    /**
     * Applications in the allocation queue (paid, no cohort assigned).
     * Requires permission: applications.view-any.
     */
    public function allocationQueue(Request $request): AnonymousResourceCollection
    {
        $query = Application::query()
            ->with(['programme', 'cohort', 'payments', 'scholarship'])
            ->whereIn('status', [ApplicationStatus::Paid->value, ApplicationStatus::Enrolled->value])
            ->whereNull('cohort_id')
            ->whereNotNull('submitted_at');

        return $this->paginated($query, $request, $this->definition(), ApplicationListResource::class);
    }

    /**
     * Allocate a paid application to an open cohort.
     * Requires permission: cohorts.manage-seats.
     */
    public function allocate(AllocateToCohortRequest $request, Application $application, AllocateToCohort $action): JsonResponse
    {
        $cohort = Cohort::findOrFail($request->validated('cohort_id'));
        $result = $action->handle($this->actor($request), $application, $cohort);

        return $this->ok(new ApplicationListResource($result->load(['programme', 'cohort', 'payments'])));
    }

    /**
     * Reassign an unpaid application to a different open cohort.
     * Requires permission: cohorts.manage-seats.
     */
    public function reassignCohort(AllocateToCohortRequest $request, Application $application, ReassignCohort $action): JsonResponse
    {
        $cohort = Cohort::findOrFail($request->validated('cohort_id'));
        $result = $action->handle($this->actor($request), $application, $cohort);

        return $this->ok(new ApplicationListResource($result->load(['programme', 'cohort', 'payments'])));
    }

    /**
     * Send a payment-window reminder. Rate-limited to once per 10 minutes per application.
     * Requires permission: applications.update.
     */
    public function remind(Request $request, Application $application, SendPaymentReminder $action): JsonResponse
    {
        $action->handle($this->actor($request), $application);

        return $this->ok(['message' => 'Reminder sent.']);
    }

    /**
     * Renew the 30-minute seat hold on a pending transfer payment.
     * Requires permission: cohorts.manage-seats.
     */
    public function renewHold(Request $request, Application $application, RenewHold $action): JsonResponse
    {
        $payment = $action->handle($this->actor($request), $application);

        return $this->ok([
            'payment_id' => $payment->id,
            'expires_at' => $payment->expires_at?->toIso8601String(),
        ]);
    }

    /**
     * Record a cash payment collected in-person.
     * Requires permission: payments.record-cash.
     */
    public function collectCash(RecordCashPaymentRequest $request, Application $application, RecordCashPayment $action): JsonResponse
    {
        $payment = $action->handle(
            $this->actor($request),
            $application,
            $request->amountKobo(),
            $request->note(),
            $request->collectedBy(),
        );

        return $this->created([
            'payment_id' => $payment->id,
            'reference' => $payment->reference,
            'status' => $payment->status->value,
        ]);
    }

    /**
     * Finance officer confirms a bank transfer payment.
     * Requires permission: payments.confirm-transfer.
     */
    public function markTransferPaid(Request $request, Application $application, ConfirmTransferPayment $action): JsonResponse
    {
        $payment = $action->handle($this->actor($request), $application);

        return $this->ok([
            'payment_id' => $payment->id,
            'reference' => $payment->reference,
            'status' => $payment->status->value,
        ]);
    }
}
