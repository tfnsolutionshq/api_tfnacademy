<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments\Concerns;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Validator;

/**
 * Proof that the caller is the applicant (email or status token) on payment calls that change data.
 *
 * While `tfn.require_payment_proof` is off, a call without proof is only logged, so the website can be updated first.
 * Whether a supplied proof matches is checked by the payment actions.
 */
trait ChecksPaymentProof
{
    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('email') || $this->filled('token')) {
                    return;
                }

                if (config('tfn.require_payment_proof')) {
                    $validator->errors()->add('email', 'Provide the applicant email address or verification token.');

                    return;
                }

                Log::warning('Payment call without proof of ownership.', [
                    'route' => $this->route()?->getName(),
                    'reference' => $this->route('reference'),
                ]);
            },
        ];
    }
}
