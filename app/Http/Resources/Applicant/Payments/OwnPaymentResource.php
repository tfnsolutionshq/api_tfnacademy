<?php

declare(strict_types=1);

namespace App\Http\Resources\Applicant\Payments;

use App\Http\Resources\Applications\Payments\PaymentResource;
use App\Models\Payment;

/**
 * @mixin Payment
 */
class OwnPaymentResource extends PaymentResource {}
