<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Audit\RecordAuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Authenticates a staff/admin user and issues a short-lived Sanctum token.
 */
final class IssueApiToken
{
    public function __construct(
        private readonly RecordAuditLog $recordAuditLog,
    ) {}

    /**
     * @return array{token: string, token_type: string, expires_at: string, user: User}
     */
    public function handle(
        string $email,
        string $password,
        string $deviceName = 'api-token',
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $normalizedEmail = strtolower(trim($email));
        $user = User::query()->where('email', $normalizedEmail)->first();

        if (! $user instanceof User || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            throw new AccessDeniedHttpException('This account has been deactivated.');
        }

        $expirationMinutes = (int) config('sanctum.expiration', 480);
        $expiresAt = CarbonImmutable::now('UTC')->addMinutes($expirationMinutes > 0 ? $expirationMinutes : 480);

        $user->forceFill(['last_login_at' => CarbonImmutable::now('UTC')])->save();

        $newAccessToken = $user->createToken($deviceName, ['*'], $expiresAt);

        $user->loadMissing(['roles', 'permissions']);

        $this->recordAuditLog->handle(
            actor: $user,
            action: 'auth.login',
            auditable: $user,
            metadata: ['device_name' => $deviceName],
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );

        return [
            'token' => $newAccessToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $user,
        ];
    }
}
