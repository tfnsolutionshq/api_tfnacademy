<?php

declare(strict_types=1);

namespace App\Actions\Admin\Scholarships;

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Actions\Payments\CalculateFee;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\PaymentEventType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PromoCodeType;
use App\Enums\ScholarshipDecision;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ScholarshipAwardedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Awards a scholarship application after the score test has been passed.
 *
 * 100% path: creates a zero-amount scholarship_full payment -> status Paid.
 *            Preferred cohort with free seats: Active (spec §4). Otherwise: allocation queue.
 * Partial path: creates an inactive scholarship promo code, holds a seat (if cohort available)
 *               and sets status back to AwaitingPayment.
 */
final class AwardScholarship
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly CalculateFee $calculateFee,
        private readonly SyncEnrolmentFromSeats $sync,
        private readonly CreateStudentUser $createStudentUser,
        private readonly CheckScholarshipEligibility $checkEligibility,
    ) {}

    public function handle(User $actor, Application $application, ?string $note = null): Application
    {
        if ($application->status !== ApplicationStatus::Assessed) {
            throw new UnprocessableEntityHttpException('Awards can only be made from the "assessed" state (test passed).');
        }

        $application->loadMissing(['scholarship', 'scholarshipDetail', 'programme', 'cohort']);

        $scholarship = $application->scholarship;
        if ($scholarship === null) {
            throw new UnprocessableEntityHttpException('No scholarship linked to this application.');
        }

        $detail = $application->scholarshipDetail;

        // Must have passed the test.
        if ($detail !== null && $detail->test_score !== null && $detail->test_pass_mark !== null) {
            if ($detail->test_score < $detail->test_pass_mark) {
                throw new ConflictHttpException('Cannot award: test score is below the pass mark.');
            }
        }

        // Re-check eligibility at award time.
        $eligibilityError = $this->checkEligibility->handle(
            $application,
            $scholarship,
            $detail?->test_score,
        );
        if ($eligibilityError !== null) {
            throw new UnprocessableEntityHttpException("Eligibility check failed: {$eligibilityError}");
        }

        $percent = $scholarship->percent;
        $feeData = $this->calculateFee->handle($application);
        $baseFeeKobo = $feeData['base_fee']->kobo();
        $awardedKobo = (int) round($baseFeeKobo * $percent / 100);
        $currency = $feeData['currency'];

        $result = DB::transaction(function () use (
            $actor, $application, $scholarship, $detail, $percent, $awardedKobo, $baseFeeKobo, $currency, $note
        ): Application {
            // Locked and re-checked so two submissions cannot both award.
            $current = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== ApplicationStatus::Assessed) {
                throw new ConflictHttpException('This application has already been decided.');
            }

            if ($percent === 100) {
                return $this->awardFull($actor, $application, $scholarship, $detail, $awardedKobo, $currency, $note);
            }

            return $this->awardPartial($actor, $application, $scholarship, $detail, $percent, $awardedKobo, $baseFeeKobo, $currency, $note);
        });

        // Student user creation outside the transaction.
        $this->createStudentUser->handle($result);

        $result->loadMissing(['programme', 'scholarship']);
        $result->notify(new ScholarshipAwardedNotification(
            $result,
            $scholarship,
            $percent,
        ));

        return $result;
    }

    private function awardFull(
        User $actor,
        Application $application,
        Scholarship $scholarship,
        ?object $detail,
        int $awardedKobo,
        string $currency,
        ?string $note,
    ): Application {
        // Create a zero-amount scholarship_full payment.
        $payment = Payment::query()->create([
            'reference' => 'SCH-FULL-'.strtoupper(Str::random(8)),
            'application_id' => $application->id,
            'method' => PaymentMethod::ScholarshipFull,
            'status' => PaymentStatus::Paid,
            'fee_kobo' => $awardedKobo,
            'discount_kobo' => $awardedKobo,
            'amount_due_kobo' => 0,
            'base_fee_kobo' => $awardedKobo,
            'discount_lines' => [[
                'type' => 'scholarship',
                'label' => $scholarship->name,
                'code' => null,
                'percent' => 100,
                'amount_kobo' => $awardedKobo,
            ]],
            'currency' => $currency,
            'paid_at' => CarbonImmutable::now('UTC'),
            'confirmed_by' => $actor->id,
            'note' => $note,
        ]);

        PaymentEvent::query()->create([
            'payment_id' => $payment->id,
            'event' => PaymentEventType::Paid,
            'from_status' => null,
            'to_status' => PaymentStatus::Paid->value,
            'actor_id' => $actor->id,
            'metadata' => ['method' => PaymentMethod::ScholarshipFull->value, 'amount_due_kobo' => 0],
        ]);

        if ($detail !== null) {
            $detail->update([
                'decision' => ScholarshipDecision::Awarded,
                'decided_at' => CarbonImmutable::now('UTC'),
                'decided_by' => $actor->id,
                'decision_note' => $note,
                'awarded_percent' => 100,
                'awarded_value_kobo' => $awardedKobo,
            ]);
        }

        // Follow spec §4: preferred cohort with free seats -> Active, else queue.
        $placedInCohort = false;
        if ($application->cohort_id !== null) {
            /** @var Cohort|null $cohort */
            $cohort = Cohort::query()->whereKey($application->cohort_id)->lockForUpdate()->first();

            if ($cohort !== null && $cohort->status === CohortStatus::Open && $cohort->seats_available > 0) {
                $alreadyConverted = SeatReservation::query()
                    ->where('application_id', $application->id)
                    ->where('cohort_id', $cohort->id)
                    ->where('status', SeatReservationStatus::Converted)
                    ->exists();

                if (! $alreadyConverted) {
                    $cohort->seats_taken += 1;
                    $cohort->save();

                    SeatReservation::query()->create([
                        'cohort_id' => $cohort->id,
                        'application_id' => $application->id,
                        'payment_id' => null,
                        'status' => SeatReservationStatus::Converted,
                        'converted_at' => CarbonImmutable::now('UTC'),
                    ]);
                }

                $application->update(['status' => ApplicationStatus::Enrolled]);
                $placedInCohort = true;
            }
        }

        if (! $placedInCohort) {
            $application->update([
                'cohort_id' => null,
                'status' => ApplicationStatus::Paid,
            ]);
        }

        $this->sync->handle($application->refresh());

        $this->audit->record(
            actor: $actor,
            action: 'scholarships.awarded_full',
            target: $application,
            metadata: [
                'scholarship_id' => $application->scholarship_id,
                'awarded_kobo' => $awardedKobo,
                'placed' => $placedInCohort,
            ],
            text: "Awarded full scholarship to {$application->name}",
        );

        return $application->refresh();
    }

    private function awardPartial(
        User $actor,
        Application $application,
        Scholarship $scholarship,
        ?object $detail,
        int $percent,
        int $awardedKobo,
        int $baseFeeKobo,
        string $currency,
        ?string $note,
    ): Application {
        // Build a unique scholarship code e.g. SCH-WOMEN-9TQX.
        $suffix = strtoupper(Str::random(4));
        $tag = strtoupper(substr($scholarship->code, 0, 6));
        $codeStr = "SCH-{$tag}-{$suffix}";

        // Bound to this applicant. The discount comes from the award; switching the code off revokes it.
        PromoCode::query()->create([
            'code' => $codeStr,
            'kind' => 'scholarship',
            'bound_email' => strtolower(trim($application->email)),
            'application_id' => $application->id,
            'type' => PromoCodeType::Percent,
            'value' => $percent,
            'label' => $scholarship->name.' discount ('.$percent.'%)',
            'max_redemptions' => 1,
            'is_active' => true,
        ]);

        if ($detail !== null) {
            $detail->update([
                'decision' => ScholarshipDecision::Awarded,
                'decided_at' => CarbonImmutable::now('UTC'),
                'decided_by' => $actor->id,
                'decision_note' => $note,
                'awarded_percent' => $percent,
                'awarded_value_kobo' => $awardedKobo,
            ]);
        }

        // Set back to AwaitingPayment with a fresh 30-min hold if cohort available.
        $windowMinutes = Setting::paymentWindowMinutes();
        $expiresAt = CarbonImmutable::now('UTC')->addMinutes($windowMinutes);

        $application->update(['status' => ApplicationStatus::AwaitingPayment]);

        if ($application->cohort_id !== null) {
            /** @var Cohort|null $cohort */
            $cohort = Cohort::query()->whereKey($application->cohort_id)->lockForUpdate()->first();

            if ($cohort !== null && $cohort->status === CohortStatus::Open && $cohort->seats_available > 0) {
                $cohort->seats_reserved += 1;
                $cohort->save();

                SeatReservation::query()->create([
                    'cohort_id' => $cohort->id,
                    'application_id' => $application->id,
                    'payment_id' => null,
                    'status' => SeatReservationStatus::Held,
                    'expires_at' => $expiresAt,
                ]);
            }
        }

        $this->sync->handle($application->refresh());

        $this->audit->record(
            actor: $actor,
            action: 'scholarships.awarded_partial',
            target: $application,
            metadata: [
                'scholarship_id' => $application->scholarship_id,
                'percent' => $percent,
                'awarded_kobo' => $awardedKobo,
                'discount_code' => $codeStr,
            ],
            text: "Awarded {$percent}% scholarship discount to {$application->name}",
        );

        return $application->refresh();
    }
}
