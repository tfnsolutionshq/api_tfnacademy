<?php

declare(strict_types=1);

namespace App\Http\Resources\Hub;

use App\Models\HubBooking;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public-safe representation of a newly requested TFN Hub booking.
 *
 * @mixin HubBooking
 */
class HubBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $unitPrice = Money::fromKobo($this->unit_price_kobo, $this->currency);
        $total = Money::fromKobo($this->total_kobo, $this->currency);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'space' => [
                'id' => $this->space->id,
                'slug' => $this->space->slug,
                'name' => $this->space->name,
                'capacity' => $this->space->capacity,
                'price_per_seat' => (bool) $this->space->price_per_seat,
                'is_exclusive' => $this->space->isExclusive(),
            ],
            'plan' => $this->plan->value,
            'units' => $this->units,
            'guests' => $this->guests,
            'seats' => $this->seats,
            'start_date' => $this->start_date->format('Y-m-d'),
            'start_time' => $this->start_time,
            'end_date' => $this->end_date->format('Y-m-d'),
            'end_time' => $this->end_time,
            'unit_price_kobo' => $unitPrice->kobo(),
            'unit_price' => $unitPrice->format(),
            'total_kobo' => $total->kobo(),
            'total' => $total->format(),
            'currency' => $this->currency,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
