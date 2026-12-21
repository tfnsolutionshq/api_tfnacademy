<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Links into the front end. The base address is the `FRONTEND_URL` setting (config `app.frontend_url`).
 */
final class FrontendUrl
{
    public static function base(): string
    {
        return rtrim((string) config('app.frontend_url'), '/');
    }

    public static function login(): string
    {
        return self::base().'/login';
    }

    /**
     * First-time password page for a new account. The token is the kind `/auth/reset-password` accepts.
     */
    public static function setPassword(string $token, string $email): string
    {
        return self::withToken('/set-password', $token, $email);
    }

    public static function resetPassword(string $token, string $email): string
    {
        return self::withToken('/reset-password', $token, $email);
    }

    private static function withToken(string $path, string $token, string $email): string
    {
        return self::base().$path.'?'.http_build_query(['token' => $token, 'email' => $email], '', '&', PHP_QUERY_RFC3986);
    }
}
