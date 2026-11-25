<?php

declare(strict_types=1);

use App\Actions\Audit\RecordAuditLog;
use App\Enums\AuditKind;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;

function seedActivity(): User
{
    $actor = userWithRole('admin', ['name' => 'Chidi Admin']);
    $record = app(RecordAuditLog::class);

    $record->handle($actor, 'payment.marked_paid', null, ['secret' => 'x'], '10.0.0.1', 'agent', text: 'Confirmed transfer TFN-1');
    $record->handle($actor, 'application.status_changed', null, [], null, null);
    $record->handle($actor, 'role.created');

    // A legacy row written before the kind column existed.
    AuditLog::query()->create(['actor_id' => $actor->id, 'actor_email' => $actor->email, 'action' => 'payment.legacy_event']);
    AuditLog::query()->where('action', 'payment.legacy_event')->update(['kind' => null]);

    return $actor;
}

test('activity requires audit-logs.view-any', function (): void {
    actingAsRole('support');
    $this->getJson('/api/v1/admin/activity')->assertForbidden();

    actingAsRole('admin');
    $this->getJson('/api/v1/admin/activity')->assertOk();
});

test('activity is newest first, paginated, and never exposes ip, user agent or metadata', function (): void {
    seedActivity();
    actingAsRole('super-admin');

    $response = $this->getJson('/api/v1/admin/activity?per_page=2')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'actor' => ['id', 'name', 'email'], 'action', 'kind', 'icon', 'text', 'created_at']], 'meta', 'links'])
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.metadata')
        ->assertJsonMissingPath('data.0.ip_address')
        ->assertJsonMissingPath('data.0.user_agent');

    expect($response->json('meta.per_page'))->toBe(2)
        ->and($response->json('meta.total'))->toBeGreaterThanOrEqual(4);
});

test('activity search matches action, actor email and text', function (): void {
    $actor = seedActivity();
    actingAsRole('super-admin');

    $this->getJson('/api/v1/admin/activity?q=Confirmed+transfer')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/activity?q=status_changed')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/activity?q='.urlencode($actor->email))->assertOk()->assertJsonCount(4, 'data');
    $this->getJson('/api/v1/admin/activity?q=zzzznomatch')->assertOk()->assertJsonCount(0, 'data');
});

test('activity filters by kind including legacy rows classified by action prefix', function (): void {
    seedActivity();
    actingAsRole('super-admin');

    $this->getJson('/api/v1/admin/activity?filter[kind]=payment')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/activity?filter[kind]=admissions')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/activity?filter[kind]=people')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/activity?filter[kind]=hub')->assertOk()->assertJsonCount(0, 'data');

    $this->getJson('/api/v1/admin/activity?filter[kind]=bogus')->assertUnprocessable()->assertJsonValidationErrors(['filter.kind']);
});

test('activity filters by actor and date range and sorts', function (): void {
    $actor = seedActivity();
    $other = userWithRole('support');
    app(RecordAuditLog::class)->handle($other, 'hub.booking_confirmed');
    actingAsRole('super-admin');

    $this->getJson("/api/v1/admin/activity?filter[actor_id]={$other->id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/activity?filter[actor_id]={$actor->id}")->assertOk()->assertJsonCount(4, 'data');

    $tomorrow = CarbonImmutable::now()->addDay()->toDateString();
    $this->getJson("/api/v1/admin/activity?filter[from]={$tomorrow}")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/activity?filter[to]='.CarbonImmutable::now()->toDateString())->assertOk()->assertJsonCount(5, 'data');

    $actions = $this->getJson('/api/v1/admin/activity?sort=action&per_page=50')->assertOk()->json('data.*.action');
    $sorted = $actions;
    sort($sorted);
    expect($actions)->toBe($sorted);
});

test('record audit log derives kind and icon from the action prefix and honours explicit values', function (): void {
    $actor = User::factory()->create();

    $derived = app(RecordAuditLog::class)->handle($actor, 'certificate.revoked');
    $explicit = app(RecordAuditLog::class)->handle($actor, 'weird.thing', null, [], null, null, AuditKind::Hub, 'Custom text', 'star');

    expect($derived->kind)->toBe('certificate')
        ->and($derived->icon)->toBe('award')
        ->and($explicit->kind)->toBe('hub')
        ->and($explicit->text)->toBe('Custom text')
        ->and($explicit->icon)->toBe('star')
        ->and(AuditKind::fromAction('unknown.action'))->toBe(AuditKind::System);
});
