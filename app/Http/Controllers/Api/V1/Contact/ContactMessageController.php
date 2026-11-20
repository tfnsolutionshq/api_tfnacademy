<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Contact;

use App\Actions\Contact\CreateContactMessage;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Http\Resources\Contact\ContactMessageResource;
use Illuminate\Http\JsonResponse;

class ContactMessageController extends ApiController
{
    /**
     * Submit a general contact message.
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function store(StoreContactMessageRequest $request, CreateContactMessage $action): JsonResponse
    {
        $message = $action->handle(
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return $this->created(new ContactMessageResource($message));
    }
}
