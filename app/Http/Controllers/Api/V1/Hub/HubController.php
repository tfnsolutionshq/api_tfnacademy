<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hub;

use App\Actions\Hub\CalculateHubBooking;
use App\Actions\Hub\CreateHubBooking;
use App\Actions\Hub\GetHubOverview;
use App\Actions\Hub\ListHubSpaces;
use App\Actions\Hub\ShowHubSpace;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Hub\HubQuoteRequest;
use App\Http\Requests\Hub\StoreHubBookingRequest;
use App\Http\Resources\Hub\HubBookingResource;
use App\Http\Resources\Hub\HubOverviewResource;
use App\Http\Resources\Hub\HubQuoteResource;
use App\Http\Resources\Hub\HubSpaceResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HubController extends ApiController
{
    /**
     * Retrieve TFN Hub address, closing time, plans, active spaces with prices, and amenities.
     *
     * Public endpoint (no permission required).
     */
    public function index(GetHubOverview $action): JsonResponse
    {
        return $this->ok(new HubOverviewResource($action->handle()));
    }

    /**
     * List all active TFN Hub spaces with their plan prices.
     *
     * Public endpoint (no permission required).
     */
    public function spaces(ListHubSpaces $action): AnonymousResourceCollection
    {
        return HubSpaceResource::collection($action->handle());
    }

    /**
     * Retrieve a single active TFN Hub space by slug with its plan prices.
     *
     * Public endpoint (no permission required).
     */
    public function showSpace(string $slug, ShowHubSpace $action): HubSpaceResource
    {
        return new HubSpaceResource($action->handle($slug));
    }

    /**
     * Compute end date, end time, seats, total fee in kobo, and availability without saving a booking.
     *
     * Public endpoint (no permission required).
     */
    public function quote(HubQuoteRequest $request, CalculateHubBooking $action): JsonResponse
    {
        $calculated = $action->handle($request->validated());
        $calculated['is_available'] = $action->isAvailable(
            space: $calculated['space'],
            startDate: $calculated['start_date'],
            startTime: $calculated['start_time'],
            endDate: $calculated['end_date'],
            endTime: $calculated['end_time'],
            requestedSeats: $calculated['seats'],
        );

        return $this->ok(new HubQuoteResource($calculated));
    }

    /**
     * Submit a TFN Hub booking request (always created as requested; never auto-confirmed).
     *
     * Public endpoint (no permission required). Rate limited and honeypot protected.
     */
    public function storeBooking(StoreHubBookingRequest $request, CreateHubBooking $action): JsonResponse
    {
        $booking = $action->handle(
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return $this->created(new HubBookingResource($booking));
    }
}
