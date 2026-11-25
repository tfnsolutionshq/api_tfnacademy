<?php

declare(strict_types=1);

namespace App\Actions\Admin\Facilitators;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\User;
use App\Notifications\FacilitatorInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Creates a facilitator account (never a staff pass) and emails a set-password link.
 */
final class InviteFacilitator
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null}  $data
     */
    public function handle(User $actor, array $data): User
    {
        $user = DB::transaction(function () use ($actor, $data): User {
            $user = new User;
            $user->forceFill([
                'name' => trim($data['name']),
                'email' => mb_strtolower(trim($data['email'])),
                'phone' => isset($data['phone']) && $data['phone'] !== '' ? $data['phone'] : null,
                'password' => Hash::make(Str::random(40)),
                'is_active' => true,
                'must_change_password' => true,
                'email_verified_at' => now(),
            ])->save();

            $user->assignRole('instructor');

            $this->audit->record(
                actor: $actor,
                action: 'facilitator.invited',
                target: $user,
                metadata: ['email' => $user->email],
                text: "Invited facilitator {$user->name}",
            );

            return $user;
        });

        $user->notify(new FacilitatorInvitationNotification(Password::broker()->createToken($user)));

        return $user;
    }
}
