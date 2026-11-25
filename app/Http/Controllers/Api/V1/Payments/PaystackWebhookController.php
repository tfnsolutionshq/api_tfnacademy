<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Api\V1\ApiController;
use App\Jobs\ProcessPaystackWebhookJob;
use App\Models\PaymentEvent;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaystackWebhookController extends ApiController
{
    /**
     * Receive and queue Paystack payment webhooks after constant-time HMAC signature verification.
     *
     * Public webhook endpoint (signature-verified, idempotent by gateway event ID).
     */
    public function __invoke(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Paystack-Signature');

        if (! $gateway->validateWebhookSignature($rawBody, $signature)) {
            return $this->error('Invalid webhook signature.', ApiErrorCode::Unauthenticated, 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->error('Invalid webhook payload.', ApiErrorCode::BadRequest, 400);
        }

        /** @var array<string, mixed> $payload */
        $event = $gateway->parseWebhookEvent($payload);

        $key = $event->dedupeKey();

        if ($key !== null && PaymentEvent::query()->where('gateway_event_id', $key)->exists()) {
            return $this->ok(['received' => true, 'duplicate' => true]);
        }

        ProcessPaystackWebhookJob::dispatch($payload);

        return $this->ok(['received' => true]);
    }
}
