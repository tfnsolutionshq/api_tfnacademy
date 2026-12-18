<?php

declare(strict_types=1);

namespace App\Actions\Applications\Tracker;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\ApplicationCode;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Saves one discount code for the next payment. The use is counted by the payment itself.
 */
final class ApplyDiscountCode
{
    public function __construct(private readonly RecordAuditLog $audit) {}

    public function handle(Application $application, string $code, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($application, $code, $actor, $ip, $userAgent): void {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            TrackerRules::assertCanPay($locked);

            $promo = PromoCode::query()->byCode($code)->first();

            // A use already held by this applicant's own unpaid attempt does not count against the limit.
            $holdsUse = $promo !== null && Payment::query()
                ->where('application_id', $locked->id)
                ->where('status', PaymentStatus::Pending->value)
                ->where('promo_code_id', $promo->id)
                ->exists();

            if ($promo === null
                || ! $promo->isValidAt(CarbonImmutable::now('UTC'), checkLimit: ! $holdsUse)
                || ($promo->isScholarship() && ! $promo->belongsToApplicant($locked))) {
                throw ValidationException::withMessages(['code' => ["That code isn't valid or has expired."]]);
            }

            // The owner's scholarship discount is already in the fee, so there is nothing to save.
            if ($promo->isScholarship()) {
                return;
            }

            $saved = ApplicationCode::query()->where('application_id', $locked->id)->first();

            if ($saved?->promo_code_id === $promo->id) {
                return;
            }

            // A code staff have since deleted no longer blocks a new one.
            if ($saved?->promoCode !== null) {
                throw new ConflictHttpException('Remove the current code before applying another one.');
            }

            ApplicationCode::query()->updateOrCreate(['application_id' => $locked->id], ['promo_code_id' => $promo->id]);

            $this->audit->handle($actor, 'application.code_applied', $locked, ['code' => $promo->code], $ip, $userAgent);
        });
    }

    public function remove(Application $application, ?User $actor = null, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($application, $actor, $ip, $userAgent): void {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if (TrackerRules::hasMoneyIn($locked)) {
                throw new ConflictHttpException('The code cannot be removed after payment.');
            }

            $saved = ApplicationCode::query()->where('application_id', $locked->id)->whereNotNull('promo_code_id')->first();

            if ($saved === null) {
                return;
            }

            $saved->update(['promo_code_id' => null]);

            $this->audit->handle($actor, 'application.code_removed', $locked, [], $ip, $userAgent);
        });
    }
}
