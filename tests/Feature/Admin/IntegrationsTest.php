<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Integration;
use App\Support\Integrations;
use Illuminate\Support\Facades\DB;

const INTEGRATIONS = '/api/v1/admin/integrations';

const SECRET = 'sk_test_integration_secret_9876';

test('an added integration keeps its secret encrypted and never returns or logs it', function (): void {
    $actor = actingAsRole('admin');

    $response = $this->postJson(INTEGRATIONS, [
        'name' => 'Sendy SMS', 'category' => 'messaging', 'enabled' => true,
        'public_key' => 'pk_123', 'secret_key' => SECRET,
        'webhook_url' => 'https://example.com/hooks/sendy', 'description' => 'Text messages.',
    ])->assertCreated()
        ->assertJsonPath('data.key', 'sendy_sms')
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.built_in', false)
        ->assertJsonPath('data.public_key', 'pk_123')
        ->assertJsonPath('data.has_secret_key', true)
        ->assertJsonPath('data.secret_key_last4', '9876');

    $list = $this->getJson(INTEGRATIONS)->assertOk();
    $stored = (string) DB::table('integrations')->value('secret_key');
    $logged = AuditLog::query()->get()->toJson();

    expect($response->getContent())->not->toContain(SECRET)
        ->and($list->getContent())->not->toContain(SECRET)
        ->and($stored)->not->toContain(SECRET)
        ->and($logged)->not->toContain(SECRET)
        ->and(Integration::query()->firstOrFail()->secret_key)->toBe(SECRET)
        ->and(collect($list->json('data.integrations'))->pluck('key'))->toContain('paystack', 'sendy_sms')
        ->and(auditCount('settings.integration_added', $actor->id))->toBe(1);
});

test('only name, category and enabled are required, and bad input is rejected', function (): void {
    actingAsRole('super-admin');

    $this->postJson(INTEGRATIONS, [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'category', 'enabled']);
    $this->postJson(INTEGRATIONS, ['name' => '!!!', 'category' => 'other', 'enabled' => false])->assertJsonValidationErrors('name');
    $this->postJson(INTEGRATIONS, [
        'name' => 'Bad', 'category' => 'nope', 'enabled' => false, 'webhook_url' => 'http://example.com',
    ])->assertJsonValidationErrors(['category', 'webhook_url']);

    $this->postJson(INTEGRATIONS, ['name' => 'Bare', 'category' => 'other', 'enabled' => false])
        ->assertCreated()
        ->assertJsonPath('data.has_secret_key', false)
        ->assertJsonPath('data.webhook_url', null);

    $this->postJson(INTEGRATIONS, ['name' => 'bare', 'category' => 'other', 'enabled' => false])->assertJsonValidationErrors('name');
});

test('a built-in name attaches to the built-in without touching the env keys', function (): void {
    config(['tfn.paystack.secret_key' => 'sk_env_value']);
    actingAsRole('super-admin');

    $this->postJson(INTEGRATIONS, ['name' => 'Paystack', 'category' => 'payment', 'enabled' => false, 'secret_key' => SECRET])
        ->assertCreated()
        ->assertJsonPath('data.key', 'paystack')
        ->assertJsonPath('data.built_in', true)
        ->assertJsonPath('data.enabled', false);

    expect(Integrations::enabled('paystack'))->toBeFalse()
        ->and(config('tfn.paystack.secret_key'))->toBe('sk_env_value')
        ->and(collect($this->getJson(INTEGRATIONS)->json('data.integrations'))->where('key', 'paystack'))->toHaveCount(1);

    // The label of a built-in whose key differs from it is recognised too.
    $this->postJson(INTEGRATIONS, ['name' => 'WhatsApp Business', 'category' => 'messaging', 'enabled' => false])
        ->assertCreated()->assertJsonPath('data.key', 'whatsapp');
});

test('switching a built-in on or off also needs settings.update', function (): void {
    actingAsRole('admin');

    $this->patchJson(INTEGRATIONS.'/paystack', ['enabled' => false])->assertForbidden();
    expect(Integrations::enabled('paystack'))->toBeTrue();

    // Saving details with the switch unchanged is allowed.
    $this->patchJson(INTEGRATIONS.'/paystack', ['enabled' => true, 'description' => 'Cards'])
        ->assertOk()->assertJsonPath('data.category', 'payment')->assertJsonPath('data.description', 'Cards');
});

test('update keeps omitted fields and clears nulls, and delete removes added ones only', function (): void {
    $actor = actingAsRole('super-admin');
    $this->postJson(INTEGRATIONS, ['name' => 'Acme', 'category' => 'other', 'enabled' => false, 'secret_key' => SECRET])->assertCreated();

    $this->patchJson(INTEGRATIONS.'/acme', ['enabled' => true, 'name' => 'Acme Pro'])
        ->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.name', 'Acme Pro')
        ->assertJsonPath('data.has_secret_key', true);
    $this->patchJson(INTEGRATIONS.'/acme', ['secret_key' => null])->assertOk()->assertJsonPath('data.has_secret_key', false);
    $this->patchJson(INTEGRATIONS.'/acme', ['name' => 'Zoom'])->assertJsonValidationErrors('name');
    $this->patchJson(INTEGRATIONS.'/unknown', ['enabled' => true])->assertNotFound();

    $this->deleteJson(INTEGRATIONS.'/paystack')->assertConflict();
    $this->deleteJson(INTEGRATIONS.'/acme')->assertNoContent();
    $this->deleteJson(INTEGRATIONS.'/acme')->assertNotFound();

    expect(Integration::query()->count())->toBe(0)
        ->and(auditCount('settings.integration_updated', $actor->id))->toBe(2)
        ->and(auditCount('settings.integration_removed', $actor->id))->toBe(1);
});

test('changes need integrations.manage', function (): void {
    $this->postJson(INTEGRATIONS, [])->assertUnauthorized();

    actingAsRole('content-manager');
    $this->postJson(INTEGRATIONS, [])->assertForbidden();
    $this->patchJson(INTEGRATIONS.'/paystack', [])->assertForbidden();
    $this->deleteJson(INTEGRATIONS.'/acme')->assertForbidden();

    expect(config('admin-areas.settings.write'))->toContain('integrations.manage');
});
