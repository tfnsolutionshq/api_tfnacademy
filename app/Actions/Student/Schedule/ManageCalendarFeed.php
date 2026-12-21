<?php

declare(strict_types=1);

namespace App\Actions\Student\Schedule;

use App\Actions\Audit\RecordAuditLog;
use App\Models\CalendarFeedToken;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The learner's opt-in calendar subscription feed. One secret URL per learner:
 *  - the secret is 256 bits of randomness, stored only as a SHA-256 hash, and shown once (in the URL this returns);
 *  - asking again rotates it: the old URL stops working at once;
 *  - revoking turns the feed off. Every change is audited (the secret never is).
 */
final class ManageCalendarFeed
{
    public function __construct(private readonly RecordAuditLog $audit) {}

    /**
     * @return array{enabled: bool, created_at: string|null, last_used_at: string|null}
     */
    public function status(User $student): array
    {
        $row = CalendarFeedToken::query()->where('user_id', $student->id)->first();

        return [
            'enabled' => $row instanceof CalendarFeedToken,
            'created_at' => $row?->created_at?->toIso8601String(),
            'last_used_at' => $row?->last_used_at?->toIso8601String(),
        ];
    }

    /**
     * Makes the feed, or replaces its secret.
     *
     * @return array{url: string, created: bool}
     */
    public function issue(User $student, ?string $ip = null, ?string $userAgent = null): array
    {
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $hash = hash('sha256', $secret);

        $created = DB::transaction(function () use ($student, $hash, $ip, $userAgent): bool {
            $this->lockOwner($student);
            $row = CalendarFeedToken::query()->where('user_id', $student->id)->first();

            if (! $row instanceof CalendarFeedToken) {
                try {
                    $row = CalendarFeedToken::query()->create(['user_id' => $student->id, 'token_hash' => $hash]);
                    $this->audit->handle($student, 'schedule.feed_created', $row, [], $ip, $userAgent);

                    return true;
                } catch (UniqueConstraintViolationException) {
                    // Not expected while the owner is locked; if it ever happens, the request can simply be repeated.
                    throw new ConflictHttpException('The calendar feed is being changed. Try again.');
                }
            }

            $row->update(['token_hash' => $hash, 'last_used_at' => null]);
            $this->audit->handle($student, 'schedule.feed_rotated', $row, [], $ip, $userAgent);

            return false;
        }, 3);

        return ['url' => URL::route('student.signed.schedule.feed', ['token' => $secret]), 'created' => $created];
    }

    /**
     * Turns the feed off. Idempotent.
     */
    public function revoke(User $student, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($student, $ip, $userAgent): void {
            $this->lockOwner($student);
            $row = CalendarFeedToken::query()->where('user_id', $student->id)->first();

            if (! $row instanceof CalendarFeedToken) {
                return;
            }

            $row->delete();
            $this->audit->handle($student, 'schedule.feed_revoked', null, ['feed_id' => $row->id], $ip, $userAgent);
        });
    }

    /**
     * Serialises changes to one learner's feed by locking their (existing) account row. Locking the feed row itself
     * would not work for the first request: a row that does not exist yet cannot be locked safely.
     */
    private function lockOwner(User $student): void
    {
        User::query()->whereKey($student->id)->lockForUpdate()->value('id');
    }
}
