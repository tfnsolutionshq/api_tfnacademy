<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use Illuminate\Http\Request;

/**
 * @mixin HubBooking
 */
class HubBookingResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'space' => ['id' => $this->space_id, 'slug' => $this->space->slug, 'name' => $this->space->name],
            'plan' => $this->plan->value,
            'units' => $this->units,
            'guests' => $this->guests,
            'seats' => $this->seats,
            'start_date' => $this->start_date->format('Y-m-d'),
            'start_time' => $this->start_time,
            'end_date' => $this->end_date->format('Y-m-d'),
            'end_time' => $this->end_time,
            ...$this->money('unit_price', $this->unit_price_kobo, $this->currency),
            ...$this->money('total', $this->total_kobo, $this->currency),
            'status' => $this->status->value,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'notes' => $this->notes,
            'paid_at' => $this->iso($this->paid_at),
            'payment_method' => $this->payment_method,
            'refund_due' => $this->status === HubBookingStatus::Cancelled && $this->paid_at !== null,
            'confirmed_at' => $this->iso($this->confirmed_at),
            'checked_in_at' => $this->iso($this->checked_in_at),
            'completed_at' => $this->iso($this->completed_at),
            'cancelled_at' => $this->iso($this->cancelled_at),
            'cancel_reason' => $this->cancel_reason,
            'created_by_staff' => $this->created_by !== null,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
