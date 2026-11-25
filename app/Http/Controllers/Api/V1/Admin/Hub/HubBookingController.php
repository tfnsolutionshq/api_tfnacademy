<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Hub;

use App\Actions\Admin\Hub\CancelHubBooking;
use App\Actions\Admin\Hub\CheckInHubBooking;
use App\Actions\Admin\Hub\CompleteHubBooking;
use App\Actions\Admin\Hub\ConfirmHubBooking;
use App\Actions\Admin\Hub\CreateAdminHubBooking;
use App\Actions\Admin\Hub\ListHubBookings;
use App\Actions\Admin\Hub\MarkHubBookingPaid;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Hub\StoreHubBookingRequest;
use App\Http\Resources\Admin\HubBookingResource;
use App\Models\HubBooking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HubBookingController extends AdminController
{
    /**
     * Requires permission: hub-bookings.view-any.
     */
    public function index(Request $request, ListHubBookings $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), HubBookingResource::class);
    }

    /**
     * Requires permission: hub-bookings.view.
     */
    public function show(HubBooking $booking): HubBookingResource
    {
        return $this->resource($booking);
    }

    /**
     * Requires permission: hub-bookings.create.
     */
    public function store(StoreHubBookingRequest $request, CreateAdminHubBooking $create): JsonResponse
    {
        return $this->created($this->resource($create->handle($this->actor($request), $request->validated())));
    }

    /**
     * Requires permission: hub-bookings.confirm.
     */
    public function confirm(Request $request, HubBooking $booking, ConfirmHubBooking $confirm): HubBookingResource
    {
        return $this->resource($confirm->handle($this->actor($request), $booking));
    }

    /**
     * Decline a request or cancel before check-in. Requires permission: hub-bookings.cancel.
     */
    public function decline(Request $request, HubBooking $booking, CancelHubBooking $cancel): HubBookingResource
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']])['reason'];

        return $this->resource($cancel->handle($this->actor($request), $booking, $reason));
    }

    /**
     * Requires permission: hub-bookings.confirm.
     */
    public function checkIn(Request $request, HubBooking $booking, CheckInHubBooking $checkIn): HubBookingResource
    {
        return $this->resource($checkIn->handle($this->actor($request), $booking));
    }

    /**
     * Requires permission: hub-bookings.confirm.
     */
    public function complete(Request $request, HubBooking $booking, CompleteHubBooking $complete): HubBookingResource
    {
        return $this->resource($complete->handle($this->actor($request), $booking));
    }

    /**
     * Requires permission: hub-bookings.record-payment.
     */
    public function markPaid(Request $request, HubBooking $booking, MarkHubBookingPaid $markPaid): HubBookingResource
    {
        $method = (string) $request->validate(['method' => ['required', 'in:cash,transfer']])['method'];

        return $this->resource($markPaid->handle($this->actor($request), $booking, $method));
    }

    private function resource(HubBooking $booking): HubBookingResource
    {
        return new HubBookingResource($booking->refresh()->load('space'));
    }
}
