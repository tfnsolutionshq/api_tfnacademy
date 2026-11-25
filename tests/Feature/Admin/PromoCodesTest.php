<?php

declare(strict_types=1);

use App\Models\Application;
use App\Models\Payment;
use App\Models\PromoCode;
use Carbon\CarbonImmutable;

const PROMOS_API = '/api/v1/admin/promo-codes';

function scholarshipCode(): PromoCode
{
    return PromoCode::factory()->create([
        'code' => 'SCH-WOMEN-AAAA',
        'kind' => 'scholarship',
        'bound_email' => 'winner@example.com',
        'application_id' => Application::factory(),
        'max_redemptions' => 1,
    ]);
}

test('creates percent and flat codes, taking naira for flat amounts', function (): void {
    $actor = actingAsRole('finance-officer');

    $this->postJson(PROMOS_API, ['code' => ' launch25 ', 'type' => 'percent', 'value' => 25, 'usage_limit' => 100])
        ->assertCreated()
        ->assertJsonPath('data.code', 'LAUNCH25')
        ->assertJsonPath('data.kind', 'campaign')
        ->assertJsonPath('data.percent', 25)
        ->assertJsonPath('data.usage_limit', 100)
        ->assertJsonPath('data.status', 'active');

    $this->postJson(PROMOS_API, ['code' => 'FLAT5000', 'type' => 'flat', 'value' => '5000.50'])
        ->assertCreated()
        ->assertJsonPath('data.amount_kobo', 500_050)
        ->assertJsonPath('data.amount', '5000.50')
        ->assertJsonPath('data.percent', null);

    expect(auditCount('promo.created', $actor->id))->toBe(2);
});

test('rejects invalid discount codes', function (array $input, string $field): void {
    actingAsRole('finance-officer');
    PromoCode::factory()->create(['code' => 'TAKEN']);

    $this->postJson(PROMOS_API, [...['code' => 'NEWCODE', 'type' => 'percent', 'value' => 10], ...$input])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'duplicate' => [['code' => 'taken'], 'code'],
    'reserved prefix' => [['code' => 'SCH-MINE'], 'code'],
    'bad characters' => [['code' => 'NO SPACES'], 'code'],
    'over 100 percent' => [['value' => 101], 'value'],
    'zero percent' => [['value' => 0], 'value'],
    'zero flat' => [['type' => 'flat', 'value' => '0'], 'value'],
    'flat 3dp' => [['type' => 'flat', 'value' => '1.001'], 'value'],
    'unknown type' => [['type' => 'bogof'], 'type'],
    'zero limit' => [['usage_limit' => 0], 'usage_limit'],
    'past expiry' => [['expires_at' => '2020-01-01'], 'expires_at'],
]);

test('edits a campaign code but not its code or type, and not below its use count', function (): void {
    actingAsRole('finance-officer');
    $code = PromoCode::factory()->flat()->create(['redemptions_count' => 3]);

    $this->patchJson(PROMOS_API."/{$code->id}", ['value' => '2500', 'usage_limit' => 3, 'label' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.amount_kobo', 250_000)
        ->assertJsonPath('data.status', 'used_up');

    $this->patchJson(PROMOS_API."/{$code->id}", ['usage_limit' => 2])->assertJsonValidationErrors(['usage_limit']);
    $this->patchJson(PROMOS_API."/{$code->id}", ['code' => 'OTHER'])->assertJsonValidationErrors(['code']);
    $this->patchJson(PROMOS_API."/{$code->id}", ['type' => 'percent'])->assertJsonValidationErrors(['type']);
    $this->patchJson(PROMOS_API."/{$code->id}", ['starts_at' => '2030-02-01', 'expires_at' => '2030-01-01'])
        ->assertJsonValidationErrors(['expires_at']);

    expect(auditCount('promo.updated'))->toBe(1);
});

test('toggles a code, writing one audit record per real change', function (): void {
    actingAsRole('finance-officer');
    $code = PromoCode::factory()->create();

    $this->postJson(PROMOS_API."/{$code->id}/toggle", ['is_active' => false])->assertOk()->assertJsonPath('data.status', 'inactive');
    $this->postJson(PROMOS_API."/{$code->id}/toggle", ['is_active' => false])->assertOk();
    $this->postJson(PROMOS_API."/{$code->id}/toggle", [])->assertJsonValidationErrors(['is_active']);

    expect($code->fresh()?->is_active)->toBeFalse()
        ->and(auditCount('promo.toggled'))->toBe(1);
});

test('deletes only unused codes', function (): void {
    actingAsRole('finance-officer');
    $unused = PromoCode::factory()->create();
    $counted = PromoCode::factory()->create(['redemptions_count' => 1]);
    $onPayment = PromoCode::factory()->create();
    Payment::factory()->create(['promo_code_id' => $onPayment->id]);

    $this->deleteJson(PROMOS_API."/{$unused->id}")->assertNoContent();
    $this->deleteJson(PROMOS_API."/{$counted->id}")->assertStatus(409);
    $this->deleteJson(PROMOS_API."/{$onPayment->id}")->assertStatus(409);

    expect(PromoCode::query()->count())->toBe(2)
        ->and(auditCount('promo.deleted'))->toBe(1);
});

test('scholarship codes can be switched off but not edited or deleted', function (): void {
    actingAsRole('finance-officer');
    $code = scholarshipCode();

    $this->patchJson(PROMOS_API."/{$code->id}", ['value' => 90])->assertStatus(409);
    $this->deleteJson(PROMOS_API."/{$code->id}")->assertStatus(409);
    $this->postJson(PROMOS_API."/{$code->id}/toggle", ['is_active' => false])->assertOk();
});

test('list searches, filters, sorts and paginates codes', function (): void {
    actingAsRole('finance-officer');
    $this->travelTo(CarbonImmutable::parse('2026-11-01', 'UTC'));
    PromoCode::factory()->create(['code' => 'ALPHA', 'label' => 'Early', 'expires_at' => '2030-01-01', 'redemptions_count' => 9]);
    $this->travelTo(CarbonImmutable::parse('2026-11-02', 'UTC'));
    PromoCode::factory()->flat()->inactive()->create(['code' => 'BBB', 'label' => 'Late', 'expires_at' => '2031-01-01']);
    $this->travelTo(CarbonImmutable::parse('2026-11-03', 'UTC'));
    scholarshipCode();

    $codes = fn (string $query): array => $this->getJson(PROMOS_API.'?'.$query)->assertOk()->json('data.*.code');

    expect($codes('q=ALPHA'))->toBe(['ALPHA'])
        ->and($codes('q=Late'))->toBe(['BBB'])
        ->and($codes('q=winner@'))->toBe(['SCH-WOMEN-AAAA'])
        ->and($codes('filter[kind]=scholarship'))->toBe(['SCH-WOMEN-AAAA'])
        ->and($codes('filter[type]=flat'))->toBe(['BBB'])
        ->and($codes('filter[is_active]=false'))->toBe(['BBB'])
        ->and($codes('sort=code'))->toBe(['ALPHA', 'BBB', 'SCH-WOMEN-AAAA'])
        ->and($codes('sort=-created_at')[0])->toBe('SCH-WOMEN-AAAA')
        ->and($codes('sort=-expires_at')[0])->toBe('BBB')
        ->and($codes('sort=-redemptions_count')[0])->toBe('ALPHA')
        ->and($codes('per_page=2&page=2'))->toHaveCount(1);

    $this->getJson(PROMOS_API.'?sort=value')->assertUnprocessable();
    $this->getJson(PROMOS_API.'?filter[code]=A')->assertUnprocessable();
    $this->getJson(PROMOS_API.'?per_page=101')->assertUnprocessable();
});

test('discount code routes need their own permissions', function (): void {
    $code = PromoCode::factory()->create();

    actingAsUserWithPermission(['admin.access', 'promo-codes.view-any']);
    $this->getJson(PROMOS_API)->assertOk();
    $this->getJson(PROMOS_API."/{$code->id}")->assertOk();
    $this->postJson(PROMOS_API, [])->assertForbidden();
    $this->patchJson(PROMOS_API."/{$code->id}", [])->assertForbidden();
    $this->postJson(PROMOS_API."/{$code->id}/toggle", [])->assertForbidden();
    $this->deleteJson(PROMOS_API."/{$code->id}")->assertForbidden();
    $this->getJson(PROMOS_API.'/'.fake()->uuid())->assertNotFound();
});
