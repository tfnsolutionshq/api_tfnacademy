<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

function makeNotification(User $user, string $type = 'App\\Notifications\\Demo', array $data = ['title' => 'Hello'], bool $read = false): DatabaseNotification
{
    return DatabaseNotification::query()->create([
        'id' => (string) Str::uuid(),
        'type' => $type,
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->getKey(),
        'data' => $data,
        'read_at' => $read ? now() : null,
    ]);
}

test('staff see only their own notifications with an unread count', function (): void {
    $me = actingAsRole('finance-officer');
    $other = userWithRole('support');

    makeNotification($me, data: ['title' => 'Mine one']);
    makeNotification($me, data: ['title' => 'Mine two'], read: true);
    makeNotification($other, data: ['title' => 'Not mine']);

    $this->getJson('/api/v1/admin/notifications')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.unread_count', 1)
        ->assertJsonMissing(['title' => 'Not mine']);

    $this->getJson('/api/v1/admin/notifications?filter[read]=false')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/notifications?filter[read]=true')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/notifications?q=two')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/notifications?filter[type]=nothing')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/notifications?per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
});

test('marking a notification read updates it and writes an audit row', function (): void {
    $me = actingAsRole('finance-officer');
    $notification = makeNotification($me);

    $this->postJson("/api/v1/admin/notifications/{$notification->id}/read")
        ->assertOk()
        ->assertJsonPath('data.read', true);

    expect($notification->fresh()->read_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'notification.read')->where('actor_id', $me->id)->count())->toBe(1);
});

test('a user cannot mark someone else\'s notification as read', function (): void {
    actingAsRole('finance-officer');
    $other = userWithRole('support');
    $notification = makeNotification($other);

    $this->postJson("/api/v1/admin/notifications/{$notification->id}/read")->assertNotFound();
    $this->postJson('/api/v1/admin/notifications/not-a-uuid/read')->assertNotFound();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('mark all read only affects the caller and is audited', function (): void {
    $me = actingAsRole('finance-officer');
    $other = userWithRole('support');

    makeNotification($me);
    makeNotification($me);
    $theirs = makeNotification($other);

    $this->postJson('/api/v1/admin/notifications/read-all')->assertOk()->assertJsonPath('data.marked_read', 2);

    expect($me->unreadNotifications()->count())->toBe(0)
        ->and($theirs->fresh()->read_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'notification.read_all')->where('actor_id', $me->id)->count())->toBe(1);
});
