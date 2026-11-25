<?php

declare(strict_types=1);

namespace App\Actions\Admin\Inbox;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Hub\CancelHubBooking;
use App\Actions\Admin\Hub\ConfirmHubBooking;
use App\Actions\Admin\Scholarships\DeclineScholarship;
use App\Actions\Admin\Scholarships\SendAptitudeTest;
use App\Actions\Applications\TransitionApplicationStatus;
use App\Actions\Payments\ExpirePayment;
use App\Actions\Payments\ReleaseSeat;
use App\Actions\Payments\ReserveSeat;
use App\Enums\ApplicationStatus;
use App\Enums\AuditKind;
use App\Enums\CareerApplicationStatus;
use App\Enums\ConsultationStatus;
use App\Enums\ContactMessageStatus;
use App\Enums\CorporateRequestStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\InboxAction;
use App\Enums\InboxType;
use App\Enums\KidsRegistrationStatus;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\HubBooking;
use App\Models\InboxRequest;
use App\Models\Payment;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ApplicationApprovedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Type-specific actions. Each changes the original record; the inbox status follows it automatically.
 */
final class PerformInboxAction
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly TransitionApplicationStatus $transition,
        private readonly ReserveSeat $reserveSeat,
        private readonly ReleaseSeat $releaseSeat,
        private readonly ExpirePayment $expirePayment,
        private readonly SendAptitudeTest $sendAptitudeTest,
        private readonly DeclineScholarship $declineScholarship,
        private readonly ConfirmHubBooking $confirmHubBooking,
        private readonly CancelHubBooking $cancelHubBooking,
    ) {}

    public function handle(User $actor, InboxRequest $request, string $actionName, ?string $note = null): InboxRequest
    {
        $action = InboxAction::tryFrom($actionName);

        if ($action === null || ! array_key_exists($actionName, $request->type->actions())) {
            throw ValidationException::withMessages([
                'action' => ["That action is not available for {$request->type->value} requests."],
            ]);
        }

        $approved = DB::transaction(function () use ($actor, $request, $action, $note): ?array {
            $source = $this->lockSource($request);
            $status = $source->getAttribute('status');
            $from = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;

            if (! in_array($from, $request->type->allowedFrom($action), true)) {
                throw new ConflictHttpException("This request cannot be changed that way: its current status is {$from}.");
            }

            $approved = $this->apply($actor, $request->type, $action, $source, $note);

            $this->audit->record(
                actor: $actor,
                action: 'request.'.str_replace('-', '_', $action->value),
                target: $request,
                metadata: ['type' => $request->type->value, 'reference' => $request->reference, 'from' => $from],
                text: "{$action->value}: {$request->reference} ({$request->name})",
                kind: AuditKind::Request,
            );

            return $approved;
        });

        if ($approved !== null) {
            $approved[0]->notify(new ApplicationApprovedNotification($approved[0], $approved[1]));
        }

        return $request->refresh();
    }

    private function lockSource(InboxRequest $request): Model
    {
        $source = $request->source()->lockForUpdate()->first();

        if ($source === null) {
            throw new ConflictHttpException('The original record no longer exists.');
        }

        return $source;
    }

    /**
     * @return array{Application, CarbonImmutable}|null the approved application and its hold expiry
     */
    private function apply(User $actor, InboxType $type, InboxAction $action, Model $source, ?string $note): ?array
    {
        $now = CarbonImmutable::now('UTC');

        if ($source instanceof HubBooking) {
            $action === InboxAction::Confirm
                ? $this->confirmHubBooking->handle($actor, $source)
                : $this->cancelHubBooking->handle($actor, $source, $note ?? 'Declined from the inbox');

            return null;
        }

        if ($source instanceof Application) {
            if ($type === InboxType::Scholarship) {
                $action === InboxAction::SendTest
                    ? $this->sendAptitudeTest->handle($actor, $source)
                    : $this->declineScholarship->handle($actor, $source, $note);

                return null;
            }

            if ($action === InboxAction::Approve) {
                return $this->approve($actor, $source);
            }

            $this->declineApplication($actor, $source, $note);

            return null;
        }

        $changes = match (true) {
            $type === InboxType::Consultation => ['status' => ConsultationStatus::ProposalSent],
            $type === InboxType::Proposal => ['status' => CorporateRequestStatus::ProposalSent],
            $type === InboxType::Contact => [
                'status' => ContactMessageStatus::Replied,
                'replied_at' => $now,
                'replied_by' => $actor->id,
                'reply_note' => $note,
            ],
            $type === InboxType::Career => [
                'status' => $action === InboxAction::Shortlist ? CareerApplicationStatus::Shortlisted : CareerApplicationStatus::Rejected,
            ],
            default => ['status' => KidsRegistrationStatus::Waitlisted],
        };

        $source->update($changes);

        return null;
    }

    /**
     * @return array{Application, CarbonImmutable}
     */
    private function approve(User $actor, Application $application): array
    {
        $application->loadMissing(['cohort', 'programme.openCohort']);
        $cohort = $application->cohort ?? $application->programme?->openCohort;

        if ($cohort === null) {
            throw new ConflictHttpException('No open cohort is available for this programme.');
        }

        $expiresAt = CarbonImmutable::now('UTC')->addMinutes(Setting::paymentWindowMinutes());

        // Throws 409 when the cohort is full or closed. Payment later takes over this hold.
        $this->reserveSeat->handle($cohort, $application, null, $expiresAt);

        $application->update(['cohort_id' => $cohort->id]);
        $application = $this->transition->handle($application, ApplicationStatus::AwaitingPayment, $actor);
        $application->load('programme');

        return [$application, $expiresAt];
    }

    private function declineApplication(User $actor, Application $application, ?string $note): void
    {
        $payments = Payment::query()->where('application_id', $application->id)->get();

        if ($payments->contains(static fn (Payment $p): bool => in_array($p->status, [PaymentStatus::AwaitingVerification, PaymentStatus::Paid], true))) {
            throw new ConflictHttpException('Money has been paid or reported for this application. Resolve the payment first.');
        }

        $payments->filter(static fn (Payment $p): bool => $p->status === PaymentStatus::Pending)
            ->each(fn (Payment $p) => $this->expirePayment->handle($p));

        SeatReservation::query()
            ->where('application_id', $application->id)
            ->where('status', SeatReservationStatus::Held)
            ->get()
            ->each(fn (SeatReservation $hold) => $this->releaseSeat->handle($hold));

        $this->transition->handle($application, ApplicationStatus::Rejected, $actor, $note);

        Enrolment::query()->where('application_id', $application->id)->first()
            ?->update(['status' => EnrolmentStatus::Withdrawn]);
    }
}
