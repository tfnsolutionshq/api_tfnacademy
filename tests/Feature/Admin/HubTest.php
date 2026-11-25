<?php

declare(strict_types=1);

use App\Enums\HubBookingStatus;
use App\Enums\HubPlan;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\InboxRequest;
use App\Models\Setting;
use App\Notifications\HubBookingStatusNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\AdminHubPermissionsSeeder;
use Database\Seeders\HubSeeder;
use Illuminate\Support\Facades\Notification;

const HUB = '/api/v1/admin/hub';

beforeEach(function (): void {
    // A Tuesday, mid-morning in Lagos.
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00:00', 'Africa/Lagos'));
    Notification::fake();
    seedRolesAndPermissions();
    app(HubSeeder::class)->run();
});

/** @return array<string, mixed> */
function hubRequest(array $overrides = []): array
{
    return [
        'space' => 'training',
        'plan' => 'hourly',
        'units' => 2,
        'guests' => 5,
        'start_date' => '2026-03-12',
        'start_time' => '09:00',
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'phone' => '08031234567',
        ...$overrides,
    ];
}

function space(string $slug): HubSpace
{
    return HubSpace::query()->where('slug', $slug)->firstOrFail();
}

// Creating: amounts, overlaps, capacity, hours --------------------------------

test('a staff booking is priced by the server, confirmed, emailed and kept out of the inbox', function (): void {
    $actor = actingAsRole('hub-manager');

    $this->postJson(HUB.'/bookings', hubRequest(['total' => '1', 'total_kobo' => 1]))
        ->assertCreated()
        ->assertJsonPath('data.total_kobo', 2_000_000)
        ->assertJsonPath('data.total', '20000.00')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.created_by_staff', true);

    $booking = HubBooking::query()->firstOrFail();
    Notification::assertSentTo($booking, HubBookingStatusNotification::class);
    $this->artisan('inbox:backfill')->assertSuccessful();

    expect(InboxRequest::query()->count())->toBe(0)
        ->and(auditCount('hub.booking_created', $actor->id))->toBe(1);

    $this->postJson(HUB.'/bookings', hubRequest(['start_date' => '2026-03-13', 'status' => 'requested']))
        ->assertCreated()->assertJsonPath('data.status', 'requested');
    $this->postJson(HUB.'/bookings', [])->assertUnprocessable()->assertJsonValidationErrors(['space', 'plan', 'name', 'email']);
});

test('an exclusive space rejects overlaps with 409 and allows back-to-back bookings', function (): void {
    actingAsRole('super-admin');
    $this->postJson(HUB.'/bookings', hubRequest())->assertCreated();

    foreach (['09:00', '10:00', '08:00'] as $start) {
        $this->postJson(HUB.'/bookings', hubRequest(['start_time' => $start]))->assertConflict();
    }

    $this->postJson(HUB.'/bookings', hubRequest(['start_time' => '11:00']))->assertCreated();
    $this->postJson(HUB.'/bookings', hubRequest(['plan' => 'daily', 'units' => 3, 'start_date' => '2026-03-11']))->assertConflict();

    expect(HubBooking::query()->count())->toBe(2);
});

test('a cancelled booking frees the slot', function (): void {
    actingAsRole('super-admin');
    $id = $this->postJson(HUB.'/bookings', hubRequest())->json('data.id');
    $this->postJson(HUB."/bookings/{$id}/decline", ['reason' => 'Customer cancelled'])->assertOk();

    $this->postJson(HUB.'/bookings', hubRequest())->assertCreated();
});

test('flexi desks are priced per seat and limited by the summed seats', function (): void {
    actingAsRole('super-admin');
    $flexi = hubRequest(['space' => 'flexi', 'plan' => 'daily', 'units' => 2, 'guests' => 7]);

    $this->postJson(HUB.'/bookings', $flexi)
        ->assertCreated()
        ->assertJsonPath('data.seats', 7)
        ->assertJsonPath('data.total_kobo', 350_000 * 2 * 7);

    $this->postJson(HUB.'/bookings', [...$flexi, 'guests' => 6])->assertConflict();
    $this->postJson(HUB.'/bookings', [...$flexi, 'guests' => 5])->assertCreated();
    $this->postJson(HUB.'/bookings', [...$flexi, 'guests' => 13])->assertUnprocessable()->assertJsonValidationErrors(['guests']);
    $this->postJson(HUB.'/bookings', [...$flexi, 'plan' => 'hourly'])->assertUnprocessable()->assertJsonValidationErrors(['plan']);
});

test('bookings stay inside opening hours and never in the past', function (array $overrides, string $field): void {
    actingAsRole('super-admin');

    $this->postJson(HUB.'/bookings', hubRequest($overrides))->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'before opening' => [['start_time' => '07:59'], 'start_time'],
    'daily before opening' => [['plan' => 'daily', 'units' => 1, 'start_time' => '06:00'], 'start_time'],
    'ends after closing' => [['start_time' => '17:00', 'units' => 2], 'start_time'],
    'starts at closing' => [['plan' => 'daily', 'units' => 1, 'start_time' => '18:00'], 'start_time'],
    'past date' => [['start_date' => '2026-03-09'], 'start_date'],
]);

test('staff may record a walk-in that started earlier today; the website may not', function (): void {
    actingAsRole('super-admin');
    $earlier = hubRequest(['start_date' => '2026-03-10', 'start_time' => '09:00']);

    $this->postJson('/api/v1/hub/bookings', [...$earlier, 'consent' => true])
        ->assertUnprocessable()->assertJsonValidationErrors(['start_time']);
    $this->postJson(HUB.'/bookings', $earlier)->assertCreated();
});

test('opening hours are editable and apply to the website too', function (): void {
    $actor = actingAsRole('hub-manager');

    $this->getJson(HUB.'/hours')->assertOk()->assertJsonPath('data.opening_time', '08:00');
    $this->putJson(HUB.'/hours', ['opening_time' => '19:00'])->assertUnprocessable();
    $this->putJson(HUB.'/hours', [])->assertUnprocessable();
    $this->putJson(HUB.'/hours', ['opening_time' => '07:00', 'closing_time' => '20:00'])
        ->assertOk()->assertJsonPath('data.closing_time', '20:00');

    $this->getJson('/api/v1/hub')->assertJsonPath('data.opening_time', '07:00')->assertJsonPath('data.closing_time', '20:00');
    $this->postJson(HUB.'/bookings', hubRequest(['start_time' => '07:00']))->assertCreated();
    $this->postJson(HUB.'/bookings', hubRequest(['start_time' => '18:00']))->assertCreated()->assertJsonPath('data.end_time', '20:00');

    expect(auditCount('settings.updated', $actor->id))->toBe(1);

    // An impossible pair written another way falls back to the defaults.
    Setting::query()->where('key', 'hub.opening_time')->update(['value' => '23:00']);
    $this->getJson(HUB.'/hours')->assertJsonPath('data.opening_time', '08:00')->assertJsonPath('data.closing_time', '18:00');
});

// Rates and spaces -------------------------------------------------------------

test('new rates show publicly and apply to new bookings only', function (): void {
    $actor = actingAsRole('hub-manager');
    $training = space('training');
    $first = $this->postJson(HUB.'/bookings', hubRequest())->json('data.id');

    $this->putJson(HUB."/spaces/{$training->id}/rates", ['hourly' => '12500.50'])
        ->assertOk()
        ->assertJsonPath('data.rates.hourly.price_kobo', 1_250_050)
        ->assertJsonPath('data.rates.daily.price_kobo', 5_000_000);

    $this->getJson('/api/v1/hub/spaces/training')->assertJsonPath('data.prices.0.price_kobo', 1_250_050);
    $this->getJson(HUB."/bookings/{$first}")
        ->assertJsonPath('data.unit_price_kobo', 1_000_000)
        ->assertJsonPath('data.total_kobo', 2_000_000);
    $this->postJson(HUB.'/bookings', hubRequest(['start_date' => '2026-03-13']))->assertJsonPath('data.total_kobo', 2_500_100);

    foreach ([['hourly' => '-1'], ['hourly' => '1.234'], ['hourly' => 'ten'], []] as $bad) {
        $this->putJson(HUB."/spaces/{$training->id}/rates", $bad)->assertUnprocessable();
    }

    $this->putJson(HUB.'/spaces/'.space('flexi')->id.'/rates', ['hourly' => '500'])->assertUnprocessable();

    expect(auditCount('hub.rates_updated', $actor->id))->toBe(1);
});

test('the meeting room guest cap is editable and enforced', function (): void {
    $actor = actingAsRole('hub-manager');
    $meeting = space('meeting');
    $booking = hubRequest(['space' => 'meeting', 'guests' => 11]);

    $this->postJson(HUB.'/bookings', $booking)->assertUnprocessable()->assertJsonValidationErrors(['guests']);
    $this->patchJson(HUB."/spaces/{$meeting->id}", ['capacity' => 12, 'features' => ['Up to 12 guests']])
        ->assertOk()->assertJsonPath('data.capacity', 12);
    $this->postJson(HUB.'/bookings', $booking)->assertCreated();
    $this->getJson('/api/v1/hub/spaces/meeting')->assertJsonPath('data.capacity', 12);
    $this->patchJson(HUB."/spaces/{$meeting->id}", ['capacity' => 0])->assertUnprocessable();
    $this->patchJson(HUB."/spaces/{$meeting->id}", [])->assertUnprocessable();

    expect(auditCount('hub.space_updated', $actor->id))->toBe(1);
});

// Status flow ------------------------------------------------------------------

test('a booking moves from request to completed, once per step', function (): void {
    $actor = actingAsRole('hub-manager');
    $booking = HubBooking::factory()->create([
        'space_id' => space('training')->id, 'start_date' => '2026-03-10', 'end_date' => '2026-03-10',
    ]);
    $url = HUB."/bookings/{$booking->id}";

    $this->postJson("{$url}/check-in")->assertConflict();
    $this->postJson("{$url}/complete")->assertConflict();

    $this->postJson("{$url}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
    $this->postJson("{$url}/confirm")->assertOk();
    $this->postJson("{$url}/mark-paid", ['method' => 'card'])->assertUnprocessable();
    $this->postJson("{$url}/mark-paid", ['method' => 'cash'])->assertOk()->assertJsonPath('data.status', 'paid');
    $this->postJson("{$url}/mark-paid", ['method' => 'transfer'])->assertOk()->assertJsonPath('data.payment_method', 'cash');
    $this->postJson("{$url}/check-in")->assertOk()->assertJsonPath('data.status', 'checked_in');
    $this->postJson("{$url}/check-in")->assertOk();
    $this->postJson("{$url}/decline", ['reason' => 'Too late'])->assertConflict();
    $this->postJson("{$url}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
    $this->postJson("{$url}/complete")->assertOk();
    $this->postJson("{$url}/decline", ['reason' => 'Too late'])->assertConflict();
    $this->postJson("{$url}/confirm")->assertConflict();

    foreach (['confirmed', 'paid', 'checked_in', 'completed'] as $verb) {
        expect(auditCount("hub.booking_{$verb}", $actor->id))->toBe(1, $verb);
    }

    Notification::assertSentToTimes($booking, HubBookingStatusNotification::class, 1);
});

test('check-in is only possible on the booked dates, and paying later keeps the status', function (): void {
    actingAsRole('super-admin');
    $future = HubBooking::factory()->confirmed()->create(['start_date' => '2026-03-11', 'end_date' => '2026-03-12']);
    $this->postJson(HUB."/bookings/{$future->id}/check-in")->assertConflict();

    $this->travelTo(CarbonImmutable::parse('2026-03-12 09:00:00', 'Africa/Lagos'));
    $this->postJson(HUB."/bookings/{$future->id}/check-in")->assertOk();
    $this->postJson(HUB."/bookings/{$future->id}/mark-paid", ['method' => 'transfer'])
        ->assertOk()->assertJsonPath('data.status', 'checked_in')->assertJsonPath('data.payment_method', 'transfer');
});

test('cancelling needs a reason, emails the customer and flags a refund when money was taken', function (): void {
    actingAsRole('super-admin');
    $booking = HubBooking::factory()->create();
    $url = HUB."/bookings/{$booking->id}";

    $this->postJson("{$url}/mark-paid", ['method' => 'cash'])->assertJsonPath('data.status', 'paid');
    $this->postJson("{$url}/decline", [])->assertUnprocessable();
    $this->postJson("{$url}/decline", ['reason' => 'Power works'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.refund_due', true);
    $this->postJson("{$url}/decline", ['reason' => 'Again'])->assertJsonPath('data.cancel_reason', 'Power works');
    $this->postJson("{$url}/mark-paid", ['method' => 'cash'])->assertOk();

    $unpaid = HubBooking::factory()->cancelled()->create();
    $this->postJson(HUB."/bookings/{$unpaid->id}/mark-paid", ['method' => 'cash'])->assertConflict();

    Notification::assertSentToTimes($booking, HubBookingStatusNotification::class, 2);
});

test('the inbox confirm and decline buttons follow the same rules and email the customer', function (string $action, HubBookingStatus $expected): void {
    actingAsRole('hub-manager');
    $this->postJson('/api/v1/hub/bookings', [...hubRequest(), 'consent' => true])->assertCreated();
    $booking = HubBooking::query()->firstOrFail();
    $request = InboxRequest::query()->firstOrFail();

    $this->postJson("/api/v1/admin/requests/{$request->id}/actions/{$action}")->assertOk();

    expect($booking->refresh()->status)->toBe($expected);
    Notification::assertSentTo($booking, HubBookingStatusNotification::class);
})->with([['confirm', HubBookingStatus::Confirmed], ['decline', HubBookingStatus::Cancelled]]);

// Overview ---------------------------------------------------------------------

test('the overview shows each space now, today\'s schedule, occupancy and 7-day revenue', function (): void {
    actingAsRole('hub-manager');
    $today = ['start_date' => '2026-03-10', 'end_date' => '2026-03-10'];

    // Training 09:00-14:00 checked in (half the day), 5 of 12 desks all day, meeting room only requested.
    HubBooking::factory()->create([
        ...$today, 'space_id' => space('training')->id, 'plan' => HubPlan::Hourly, 'start_time' => '09:00', 'end_time' => '14:00',
        'status' => HubBookingStatus::CheckedIn, 'total_kobo' => 700,
    ])->forceFill(['paid_at' => now()])->save();
    HubBooking::factory()->confirmed()->create([
        ...$today, 'space_id' => space('flexi')->id, 'start_time' => '08:00', 'seats' => 5, 'guests' => 5,
    ]);
    HubBooking::factory()->create([...$today, 'space_id' => space('meeting')->id, 'start_time' => '09:00']);

    // Revenue: six days ago counts, seven days ago and cancelled do not.
    HubBooking::factory()->completed()->create(['total_kobo' => 300])->forceFill(['paid_at' => now()->subDays(6)])->save();
    HubBooking::factory()->completed()->create(['total_kobo' => 5000])->forceFill(['paid_at' => now()->subDays(7)])->save();
    HubBooking::factory()->cancelled()->create(['total_kobo' => 9000])->forceFill(['paid_at' => now()])->save();

    $data = $this->getJson(HUB.'/overview')->assertOk()->json('data');
    $spaces = collect($data['spaces'])->keyBy('slug');

    expect($spaces['training']['state'])->toBe('occupied')
        ->and((float) $spaces['training']['occupancy_percent'])->toBe(50.0)
        ->and($spaces['flexi']['state'])->toBe('reserved')
        ->and($spaces['flexi']['seats_in_use'])->toBe(5)
        ->and((float) $spaces['flexi']['occupancy_percent'])->toBe(41.7)
        ->and($spaces['meeting']['state'])->toBe('vacant')
        ->and((float) $spaces['meeting']['occupancy_percent'])->toBe(0.0)
        ->and($data['schedule'])->toHaveCount(3)
        ->and($data['revenue_7_days']['amount_kobo'])->toBe(1000);
});

// Lists and permissions --------------------------------------------------------

test('the booking list supports search, every filter, every sort and pagination bounds', function (): void {
    actingAsRole('hub-manager');
    $training = space('training');
    $ada = HubBooking::factory()->create([
        'name' => 'Ada', 'space_id' => $training->id, 'start_date' => '2026-03-11', 'end_date' => '2026-03-11', 'total_kobo' => 100,
    ]);
    HubBooking::factory()->confirmed()->create([
        'name' => 'Bola', 'space_id' => space('flexi')->id, 'plan' => HubPlan::Monthly,
        'start_date' => '2026-04-01', 'end_date' => '2026-04-30', 'total_kobo' => 900,
    ]);
    HubBooking::query()->whereKey($ada->id)->update(['created_at' => now()->subDay()]);

    $names = fn (string $query): array => $this->getJson(HUB."/bookings?{$query}")->assertOk()->json('data.*.name');

    expect($names(''))->toBe(['Bola', 'Ada'])
        ->and($names('q=ada'))->toBe(['Ada'])
        ->and($names("q={$ada->reference}"))->toBe(['Ada'])
        ->and($names("filter[space_id]={$training->id}"))->toBe(['Ada'])
        ->and($names('filter[status]=confirmed'))->toBe(['Bola'])
        ->and($names('filter[plan]=monthly'))->toBe(['Bola'])
        ->and($names('filter[date_from]=2026-04-15'))->toBe(['Bola'])
        ->and($names('filter[date_to]=2026-03-11'))->toBe(['Ada']);

    foreach (['start_date', 'created_at', 'total'] as $sort) {
        expect($names("sort={$sort}"))->toBe(['Ada', 'Bola'], $sort)
            ->and($names("sort=-{$sort}"))->toBe(['Bola', 'Ada'], "-{$sort}");
    }

    $this->getJson(HUB.'/bookings?per_page=1&page=2')->assertJsonPath('data.0.name', 'Ada')->assertJsonPath('meta.total', 2);
    $this->getJson(HUB.'/bookings?per_page=101')->assertUnprocessable();
    $this->getJson(HUB.'/bookings?filter[email]=x')->assertUnprocessable();
    $this->getJson(HUB.'/bookings?sort=email')->assertUnprocessable();
});

test('the space list supports search, filter, sorts and pagination bounds', function (): void {
    actingAsRole('hub-manager');

    $slugs = fn (string $query): array => $this->getJson(HUB."/spaces?{$query}")->assertOk()->json('data.*.slug');

    expect($slugs(''))->toBe(['training', 'flexi', 'meeting'])
        ->and($slugs('q=flexi'))->toBe(['flexi'])
        ->and($slugs('filter[is_active]=false'))->toBe([])
        ->and($slugs('sort=-sort_order'))->toBe(['meeting', 'flexi', 'training'])
        ->and($slugs('sort=name'))->toBe(['meeting', 'flexi', 'training'])
        ->and($slugs('sort=capacity'))->toBe(['meeting', 'flexi', 'training']);

    $this->getJson(HUB.'/spaces?per_page=101')->assertUnprocessable();
    $this->getJson(HUB.'/spaces?filter[slug]=x')->assertUnprocessable();
    $this->getJson(HUB.'/spaces?sort=slug')->assertUnprocessable();
});

test('hub permissions are separate for reading, booking, pricing and payments', function (): void {
    $booking = HubBooking::factory()->create();
    $url = HUB."/bookings/{$booking->id}";
    $training = space('training');

    actingAsRole('finance-officer');
    $this->getJson(HUB.'/overview')->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'hub-bookings.view-any', 'hub-bookings.view']);
    $this->getJson(HUB.'/overview')->assertOk();
    $this->getJson($url)->assertOk();
    $this->postJson(HUB.'/bookings', hubRequest())->assertForbidden();
    $this->postJson("{$url}/mark-paid", ['method' => 'cash'])->assertForbidden();
    $this->putJson(HUB."/spaces/{$training->id}/rates", ['hourly' => '1'])->assertForbidden();
    $this->putJson(HUB.'/hours', ['opening_time' => '09:00'])->assertForbidden();

    actingAsRole('super-admin');
    $this->getJson(HUB.'/bookings/00000000-0000-7000-8000-000000000000')->assertNotFound();
    $this->getJson(HUB.'/bookings/not-a-uuid')->assertNotFound();
});

test('the live-database grant gives hub managers the new permissions, repeatably', function (): void {
    AdminHubPermissionsSeeder::grant();
    AdminHubPermissionsSeeder::grant();

    expect(userWithRole('hub-manager')->can('hub-bookings.record-payment'))->toBeTrue()
        ->and(userWithRole('support')->can('hub-bookings.create'))->toBeFalse();
});
