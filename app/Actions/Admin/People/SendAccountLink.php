<?php

declare(strict_types=1);

namespace App\Actions\Admin\People;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\User;
use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Emails an expiring, single-use set-password link: either a repeat invitation or an admin password reset.
 */
final class SendAccountLink
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * Only for accounts that have not set a password yet.
     *
     * @param  Closure(string): Notification  $notification  builds the email from the new token
     */
    public function invite(User $actor, User $target, string $subject, Closure $notification): void
    {
        $this->assertActive($target);

        if (! $target->must_change_password) {
            throw new ConflictHttpException('This account has already set a password.');
        }

        $this->send($actor, $target, "{$subject}.invite_resent", "Resent the invitation to {$target->name}", $notification);
    }

    /**
     * Signs the account out everywhere. The old password keeps working until the link is used.
     *
     * @param  Closure(string): Notification  $notification
     */
    public function reset(User $actor, User $target, string $subject, Closure $notification): void
    {
        $this->assertActive($target);
        $target->tokens()->delete();

        $this->send($actor, $target, "{$subject}.password_reset_sent", "Sent a password reset to {$target->name}", $notification);
    }

    private function assertActive(User $target): void
    {
        if (! $target->is_active) {
            throw new ConflictHttpException('This account is deactivated. Activate it first.');
        }
    }

    /**
     * @param  Closure(string): Notification  $notification
     */
    private function send(User $actor, User $target, string $action, string $text, Closure $notification): void
    {
        $target->notify($notification(Password::broker()->createToken($target)));

        $this->audit->record(actor: $actor, action: $action, target: $target, metadata: ['email' => $target->email], text: $text);
    }
}
