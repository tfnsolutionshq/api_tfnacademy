<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * @mixin Cohort
 */
class CohortResource extends AdminResource
{
    private bool $withPending = false;

    /**
     * Adds the count of applications pointing at this cohort that hold no seat yet.
     */
    public function withPendingApplications(): static
    {
        $this->withPending = true;

        return $this;
    }

    private function standardFeeKobo(Request $request): int
    {
        if (! $request->attributes->has('standard_fee_kobo')) {
            $request->attributes->set('standard_fee_kobo', Setting::courseFeeKobo());
        }

        return (int) $request->attributes->get('standard_fee_kobo');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $programme = $this->programme;
        $full = $this->seats_available === 0;
        $fee = $this->fee_kobo !== null
            ? $this->money('fee', $this->fee_kobo, $this->currency)
            : ['fee_kobo' => null, 'fee' => null];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'programme' => $programme !== null
                ? ['id' => $programme->id, 'name' => $programme->name, 'slug' => $programme->slug]
                : null,
            'mode' => $this->mode?->value,
            'status' => $this->status->value,
            'display_status' => $this->status === CohortStatus::Open && $full ? 'full' : $this->status->value,
            'enrolment_open' => $this->status === CohortStatus::Open,
            // The cohort the public site currently shows and charges for this programme.
            'is_current_intake' => $programme?->openCohort?->id === $this->id,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'capacity' => $this->seats_total,
            'seats_reserved' => $this->seats_reserved,
            'seats_taken' => $this->seats_taken,
            'seats_left' => $this->seats_available,
            'is_full' => $full,
            ...$fee,
            ...$this->money('effective_fee', $this->effectiveFeeKobo($this->standardFeeKobo($request), $programme), $this->currency),
            'currency' => $this->currency,
            'venue' => $this->venue,
            'whatsapp_link' => $this->whatsapp_link,
            'weekly_days' => $this->weekly_days ?? [],
            'start_time' => $this->start_time,
            'session_minutes' => $this->session_minutes,
            'programme_version' => $this->programme_version,
            'facilitators' => $this->facilitators->map(static fn (CohortFacilitator $f): array => [
                'user_id' => $f->user_id,
                'name' => $f->user?->name,
                'role' => $f->role->value,
            ])->values()->all(),
            'pending_applications_count' => $this->when($this->withPending, fn (): int => $this->resource->applications()
                ->whereNotIn('status', array_map(static fn (ApplicationStatus $s): string => $s->value, [
                    ApplicationStatus::Paid, ApplicationStatus::Enrolled, ApplicationStatus::Withdrawn,
                    ApplicationStatus::Rejected, ApplicationStatus::Declined, ApplicationStatus::Expired,
                ]))
                ->whereDoesntHave('seatReservations', static fn (Builder $q): Builder => $q->whereIn('status', [
                    SeatReservationStatus::Held->value, SeatReservationStatus::Converted->value,
                ]))
                ->count()),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
