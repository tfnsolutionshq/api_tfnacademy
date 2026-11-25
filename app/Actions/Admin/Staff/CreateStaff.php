<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Creates a staff account with a random password and `must_change_password`, then emails a set-password link.
 */
final class CreateStaff
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null}  $data
     * @param  list<string>  $roles
     */
    public function handle(User $actor, array $data, array $roles): User
    {
        if (in_array(LastSuperAdminGuard::ROLE, $roles, true) && ! $actor->hasRole(LastSuperAdminGuard::ROLE)) {
            throw new AuthorizationException('Only a super-admin can assign the super-admin role.');
        }

        $user = DB::transaction(function () use ($actor, $data, $roles): User {
            $user = new User;
            $user->forceFill([
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'phone' => isset($data['phone']) && $data['phone'] !== '' ? $data['phone'] : null,
                'password' => Hash::make(Str::random(40)),
                'is_active' => true,
                'must_change_password' => true,
                'email_verified_at' => now(),
            ])->save();

            $user->syncRoles($roles);

            $this->audit->record(
                actor: $actor,
                action: 'staff.created',
                target: $user,
                metadata: ['email' => $user->email, 'roles' => $roles],
                text: "Created staff account for {$user->name}",
            );

            return $user;
        });

        $token = Password::broker()->createToken($user);
        $user->notify(new StaffInvitationNotification($token));

        return $user->load('roles');
    }
}
