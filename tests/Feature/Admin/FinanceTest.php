<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ScholarshipDecision;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\DataExport;
use App\Models\MediaAsset;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Programme;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SeatReservation;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

const FINANCE_API = '/api/v1/admin';

beforeEach(function (): void {
    $this->seed(SettingSeeder::class);
    Notification::fake();
    Storage::fake('local');
});

/** A bank transfer the student says they have made, holding a seat. */
function reportedTransfer(?Cohort $cohort = null, array $payment = []): Payment
{
    $cohort ??= Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::AwaitingPayment,
    ]);

    $record = Payment::factory()->transfer()->create([
        'application_id' => $application->id,
        'status' => PaymentStatus::AwaitingVerification,
        ...$payment,
    ]);

    $cohort->increment('seats_reserved');
    SeatReservation::query()->create([
        'cohort_id' => $cohort->id,
        'application_id' => $application->id,
        'payment_id' => $record->id,
        'status' => SeatReservationStatus::Held,
    ]);

    return $record;
}

// ── list ────────────────────────────────────────────────────────────────────

test('payments list searches, filters, sorts and paginates', function (): void {
    actingAsRole('finance-officer');
    $this->travelTo(CarbonImmutable::parse('2026-11-01 10:00:00', 'UTC'));

    $programme = Programme::factory()->create();
    $cohort = Cohort::factory()->create(['programme_id' => $programme->id]);
    $ada = Application::factory()->create(['name' => 'Ada Obi', 'email' => 'ada@example.com', 'programme_id' => $programme->id, 'cohort_id' => $cohort->id]);

    $old = Payment::factory()->transfer()->create([
        'application_id' => $ada->id, 'reference' => 'PAY-111111', 'narration' => 'TFN-90001', 'amount_due_kobo' => 100,
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    $code = PromoCode::factory()->create();
    $new = Payment::factory()->paid()->create(['reference' => 'PAY-222222', 'amount_due_kobo' => 500, 'promo_code_id' => $code->id]);

    $refs = fn (string $query): array => $this->getJson(FINANCE_API.'/payments?'.$query)->assertOk()->json('data.*.reference');

    expect($refs('q=Ada'))->toBe(['PAY-111111'])
        ->and($refs('q=ada@example'))->toBe(['PAY-111111'])
        ->and($refs('q=TFN-90001'))->toBe(['PAY-111111'])
        ->and($refs('q=222222'))->toBe(['PAY-222222'])
        ->and($refs('filter[status]=paid'))->toBe(['PAY-222222'])
        ->and($refs('filter[status]=paid,pending'))->toHaveCount(2)
        ->and($refs('filter[method]=transfer'))->toBe(['PAY-111111'])
        ->and($refs("filter[application_id]={$ada->id}"))->toBe(['PAY-111111'])
        ->and($refs("filter[programme_id]={$programme->id}"))->toBe(['PAY-111111'])
        ->and($refs("filter[cohort_id]={$cohort->id}"))->toBe(['PAY-111111'])
        ->and($refs("filter[promo_code_id]={$code->id}"))->toBe(['PAY-222222'])
        ->and($refs('filter[from]=2026-11-10'))->toBe(['PAY-222222'])
        ->and($refs('filter[to]=2026-11-10'))->toBe(['PAY-111111'])
        ->and($refs('filter[paid_from]=2026-11-20'))->toBe(['PAY-222222'])
        ->and($refs('filter[paid_to]=2026-11-19'))->toBe([])
        ->and($refs('sort=created_at'))->toBe(['PAY-111111', 'PAY-222222'])
        ->and($refs('sort=-paid_at')[0])->toBe('PAY-222222')
        ->and($refs('sort=amount'))->toBe(['PAY-111111', 'PAY-222222'])
        ->and($refs('sort=-reference'))->toBe(['PAY-222222', 'PAY-111111'])
        ->and($refs('sort=status'))->toBe(['PAY-222222', 'PAY-111111'])
        ->and($refs('per_page=1&page=2'))->toHaveCount(1);

    $this->getJson(FINANCE_API.'/payments?sort=gateway_payload')->assertUnprocessable()->assertJsonValidationErrors(['sort']);
    $this->getJson(FINANCE_API.'/payments?filter[note]=x')->assertUnprocessable()->assertJsonValidationErrors(['filter.note']);
    $this->getJson(FINANCE_API.'/payments?per_page=101')->assertUnprocessable();
});

test('a payment shows naira and kobo, labels, history, and never gateway data', function (): void {
    actingAsRole('finance-officer');
    $payment = Payment::factory()->paid()->create([
        'base_fee_kobo' => 15_000_000,
        'discount_kobo' => 1_500_000,
        'amount_due_kobo' => 13_500_050,
        'gateway_payload' => ['secret' => 'x'],
        'discount_lines' => [['type' => 'promo', 'label' => 'Ten', 'code' => 'TFN10', 'percent' => 10, 'amount_kobo' => 1_500_000]],
    ]);
    PaymentEvent::factory()->create(['payment_id' => $payment->id, 'metadata' => ['needs_review' => 'amount_mismatch']]);

    $response = $this->getJson(FINANCE_API."/payments/{$payment->id}")->assertOk()
        ->assertJsonPath('data.status_label', 'Confirmed')
        ->assertJsonPath('data.method_label', 'Online')
        ->assertJsonPath('data.amount_due_kobo', 13_500_050)
        ->assertJsonPath('data.amount_due', '135000.50')
        ->assertJsonPath('data.base_fee', '150000.00')
        ->assertJsonPath('data.discount_lines.0.amount', '15000.00')
        ->assertJsonPath('data.events.0.needs_review', 'amount_mismatch');

    expect($response->json('data'))->not->toHaveKeys(['gateway_payload', 'receipt_path']);
});

// ── permissions ─────────────────────────────────────────────────────────────

test('finance routes are closed to staff without the finance permissions', function (): void {
    actingAsRole('admissions-officer');
    $payment = reportedTransfer();

    foreach (['payments', "payments/{$payment->id}", "payments/{$payment->id}/receipt", 'finance/kpis', 'finance/funding-summary'] as $path) {
        $this->getJson(FINANCE_API."/{$path}")->assertForbidden();
    }

    $this->postJson(FINANCE_API."/payments/{$payment->id}/confirm-transfer")->assertForbidden();
    $this->postJson(FINANCE_API.'/payments/exports')->assertForbidden();
});

test('each finance route opens with exactly its permission', function (): void {
    $payment = reportedTransfer();

    actingAsUserWithPermission(['admin.access', 'payments.view-any']);
    $this->getJson(FINANCE_API.'/payments')->assertOk();
    $this->getJson(FINANCE_API."/payments/{$payment->id}")->assertForbidden();

    actingAsSuperAdmin();
    $this->getJson(FINANCE_API."/payments/{$payment->id}")->assertOk();
    $this->getJson(FINANCE_API.'/payments/'.fake()->uuid())->assertNotFound();
    $this->getJson(FINANCE_API.'/payments/not-a-uuid')->assertNotFound();
});

// ── confirm transfer ────────────────────────────────────────────────────────

test('confirming a transfer pays and places the student once, however often it is repeated', function (): void {
    $actor = actingAsRole('finance-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $payment = reportedTransfer($cohort);

    foreach (range(1, 2) as $ignored) {
        $this->postJson(FINANCE_API."/payments/{$payment->id}/confirm-transfer", [
            'amount' => '150000',
            'narration' => strtolower((string) $payment->narration),
        ])->assertOk()->assertJsonPath('data.status', 'paid');
    }

    expect($cohort->fresh()?->seats_taken)->toBe(1)
        ->and($cohort->fresh()?->seats_reserved)->toBe(0)
        ->and($payment->application->fresh()?->status)->toBe(ApplicationStatus::Enrolled)
        ->and($payment->fresh()?->confirmed_by)->toBe($actor->id)
        ->and(auditCount('payment.marked_paid', $actor->id))->toBe(1);
});

test('confirmation rejects a wrong amount, narration or malformed number', function (array $input, string $field): void {
    actingAsRole('finance-officer');
    $payment = reportedTransfer();

    $this->postJson(FINANCE_API."/payments/{$payment->id}/confirm-transfer", $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect($payment->fresh()?->status)->toBe(PaymentStatus::AwaitingVerification);
})->with([
    'short amount' => [['amount' => '149999.99'], 'amount'],
    'three decimals' => [['amount' => '150000.001'], 'amount'],
    'negative' => [['amount' => '-1'], 'amount'],
    'narration' => [['narration' => 'TFN-00000'], 'narration'],
]);

test('a late transfer on an expired window is accepted and queued when the cohort has filled', function (): void {
    actingAsRole('finance-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 1, 'seats_taken' => 1]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id, 'status' => ApplicationStatus::AwaitingPayment]);
    $payment = Payment::factory()->expired()->create(['application_id' => $application->id]);

    $this->postJson(FINANCE_API."/payments/{$payment->id}/confirm-transfer")->assertOk();

    expect($application->fresh()?->status)->toBe(ApplicationStatus::Paid)
        ->and($application->fresh()?->cohort_id)->toBeNull()
        ->and($cohort->fresh()?->seats_taken)->toBe(1);
});

test('only an open transfer on a live, unpaid application can be confirmed', function (): void {
    actingAsRole('finance-officer');
    $url = fn (Payment $p): string => FINANCE_API."/payments/{$p->id}/confirm-transfer";

    $this->postJson($url(Payment::factory()->create(['method' => PaymentMethod::Online])))->assertUnprocessable();
    $this->postJson($url(reportedTransfer(payment: ['status' => PaymentStatus::Failed])))->assertStatus(409);

    $withdrawn = reportedTransfer();
    $withdrawn->application->update(['status' => ApplicationStatus::Withdrawn]);
    $this->postJson($url($withdrawn))->assertStatus(409);

    $alreadyPaid = reportedTransfer();
    $alreadyPaid->application->update(['status' => ApplicationStatus::Paid]);
    $this->postJson($url($alreadyPaid))->assertStatus(409);
});

// ── receipt ─────────────────────────────────────────────────────────────────

test('receipt downloads as a PDF for confirmed payments only', function (): void {
    actingAsRole('finance-officer');

    $this->get(FINANCE_API.'/payments/'.reportedTransfer()->id.'/receipt', ['Accept' => 'application/json'])->assertStatus(409);

    $paid = Payment::factory()->paid()->create();
    $response = $this->get(FINANCE_API."/payments/{$paid->id}/receipt")->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});

// ── export ──────────────────────────────────────────────────────────────────

test('export writes a filtered, formula-safe CSV that only export holders can download', function (): void {
    $actor = actingAsRole('finance-officer');
    $application = Application::factory()->create(['name' => '=HYPERLINK("x")']);
    Payment::factory()->paid()->create(['application_id' => $application->id, 'reference' => 'PAY-777777', 'amount_due_kobo' => 12_345]);
    Payment::factory()->create(['reference' => 'PAY-888888']);

    $response = $this->postJson(FINANCE_API.'/payments/exports', ['filter' => ['status' => 'paid']])->assertStatus(202);
    $show = $this->getJson(FINANCE_API.'/payments/exports/'.$response->json('data.id'))->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.row_count', 1);

    $url = (string) $show->json('data.download_url');
    $csv = $this->get($url)->assertOk()->streamedContent();

    expect($csv)->toContain('PAY-777777')
        ->toContain('123.45')
        ->toContain("'=HYPERLINK")
        ->not->toContain('PAY-888888')
        ->and(auditCount('payment.exported', $actor->id))->toBe(1);

    $media = MediaAsset::query()->where('collection', DataExport::COLLECTION)->firstOrFail();

    $actor->syncRoles([]);
    $this->get($url, ['Accept' => 'application/json'])->assertForbidden();

    // Media library access does not reach export files.
    actingAsUserWithPermission(['admin.access', 'media.view-any', 'media.delete', 'media.upload']);
    expect($this->getJson(FINANCE_API.'/files')->assertOk()->json('data'))->toBe([]);
    $this->getJson(FINANCE_API."/files/{$media->id}")->assertNotFound();
    $this->deleteJson(FINANCE_API."/files/{$media->id}")->assertNotFound();
    $this->postJson(FINANCE_API.'/files', ['collection' => DataExport::COLLECTION])->assertJsonValidationErrors(['collection']);
});

test('export rejects unlisted filters before queuing anything', function (): void {
    actingAsRole('finance-officer');

    $this->postJson(FINANCE_API.'/payments/exports', ['filter' => ['note' => 'x']])->assertUnprocessable();

    expect(DataExport::query()->count())->toBe(0);
});

// ── figures ─────────────────────────────────────────────────────────────────

test('finance KPIs are computed from payment records', function (): void {
    actingAsRole('finance-officer');
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));

    Payment::factory()->paid()->create(['amount_due_kobo' => 1_000_050, 'discount_kobo' => 200]);
    Payment::factory()->paid()->create(['amount_due_kobo' => 500_000, 'method' => PaymentMethod::Cash, 'paid_at' => '2026-10-02 10:00:00']);
    Payment::factory()->transfer()->create(['status' => PaymentStatus::AwaitingVerification, 'amount_due_kobo' => 700]);
    Payment::factory()->create(['amount_due_kobo' => 900]);
    Payment::factory()->create(['status' => PaymentStatus::Failed]);

    $this->getJson(FINANCE_API.'/finance/kpis')->assertOk()
        ->assertJsonPath('data.revenue_collected_kobo', 1_500_050)
        ->assertJsonPath('data.revenue_collected', '15000.50')
        ->assertJsonPath('data.revenue_this_month_kobo', 1_000_050)
        ->assertJsonPath('data.discounts_given_kobo', 200)
        ->assertJsonPath('data.transfers_to_confirm.count', 1)
        ->assertJsonPath('data.transfers_to_confirm.amount', '7.00')
        ->assertJsonPath('data.awaiting_payment.amount_kobo', 900)
        ->assertJsonPath('data.failed_count', 1)
        ->assertJsonPath('data.by_method.2.method', 'cash')
        ->assertJsonPath('data.by_method.2.amount_kobo', 500_000);

    $this->getJson(FINANCE_API.'/finance/kpis?from=2026-11-01')->assertJsonPath('data.revenue_collected_kobo', 1_000_050);
    $this->getJson(FINANCE_API.'/finance/kpis?from=2026-11-05&to=2026-11-01')->assertUnprocessable();
});

test('funding summary totals the value awarded per scholarship', function (): void {
    actingAsRole('finance-officer');
    $scholarship = Scholarship::factory()->create(['name' => 'Women in Tech', 'percent' => 60]);

    foreach ([ScholarshipDecision::Awarded, ScholarshipDecision::Awarded, ScholarshipDecision::Declined] as $decision) {
        ScholarshipApplicationDetail::factory()->create([
            'application_id' => Application::factory()->scholarship($scholarship),
            'decision' => $decision,
            'awarded_value_kobo' => $decision === ScholarshipDecision::Awarded ? 9_000_000 : null,
        ]);
    }

    $this->getJson(FINANCE_API.'/finance/funding-summary')->assertOk()
        ->assertJsonPath('data.scholarships.0.name', 'Women in Tech')
        ->assertJsonPath('data.scholarships.0.awards', 2)
        ->assertJsonPath('data.scholarships.0.awarded', '180000.00')
        ->assertJsonPath('data.total_awarded_kobo', 18_000_000);
});

// ── cash ────────────────────────────────────────────────────────────────────

test('cash records who collected it', function (): void {
    actingAsRole('finance-officer');
    $collector = userWithRole('admissions-officer');
    $application = Application::factory()->create(['status' => ApplicationStatus::AwaitingPayment]);
    $url = FINANCE_API."/admissions/{$application->id}/collect-cash";

    $this->postJson($url, ['amount' => '150000', 'collected_by' => userWithRole('student')->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['collected_by']);

    $this->postJson($url, ['amount' => '150000', 'collected_by' => $collector->id])->assertCreated();

    expect(Payment::query()->where('application_id', $application->id)->firstOrFail()->collected_by)->toBe($collector->id);
});
