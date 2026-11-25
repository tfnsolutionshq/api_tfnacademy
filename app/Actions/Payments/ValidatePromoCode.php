<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Application;
use App\Models\PromoCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Validates a promo code against an application's fee and returns computed discount breakdown.
 */
final class ValidatePromoCode
{
    public function __construct(
        private readonly CalculateFee $calculateFee,
    ) {}

    /**
     * @return array{
     *     promo_code: PromoCode,
     *     fee_kobo: int,
     *     discount_kobo: int,
     *     total_due_kobo: int,
     *     fee: string,
     *     discount: string,
     *     total_due: string,
     *     currency: string
     * }
     */
    public function handle(string $code, string $applicationReference): array
    {
        $normalizedRef = strtoupper(trim($applicationReference));

        $application = Application::query()
            ->with(['cohort', 'scholarship'])
            ->where('reference', $normalizedRef)
            ->first();

        if ($application === null) {
            throw (new ModelNotFoundException)->setModel(Application::class, [$normalizedRef]);
        }

        $promoCode = PromoCode::query()->byCode($code)->first();

        if ($promoCode === null
            || ! $promoCode->isValidAt(CarbonImmutable::now('UTC'))
            || ($promoCode->isScholarship() && ! $promoCode->belongsToApplicant($application))) {
            throw ValidationException::withMessages([
                'code' => ["That code isn't valid or has expired."],
            ]);
        }

        // The owner's scholarship discount is already in the fee, so it is not applied twice.
        $amounts = $this->calculateFee->handle($application, $promoCode->isScholarship() ? null : $promoCode);

        return [
            'promo_code' => $promoCode,
            'fee_kobo' => $amounts['fee']->kobo(),
            'discount_kobo' => $amounts['discount']->kobo(),
            'total_due_kobo' => $amounts['amount_due']->kobo(),
            'fee' => $amounts['fee']->format(),
            'discount' => $amounts['discount']->format(),
            'total_due' => $amounts['amount_due']->format(),
            'currency' => $amounts['currency'],
        ];
    }
}
