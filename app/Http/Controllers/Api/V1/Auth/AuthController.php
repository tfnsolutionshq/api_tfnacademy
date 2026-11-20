<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ChangeUserPassword;
use App\Actions\Auth\IssueApiToken;
use App\Actions\Auth\ResetUserPassword;
use App\Actions\Auth\RevokeApiTokens;
use App\Actions\Auth\SendPasswordResetLink;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Auth\ApiChangePasswordRequest;
use App\Http\Requests\Auth\ApiForgotPasswordRequest;
use App\Http\Requests\Auth\ApiLoginRequest;
use App\Http\Requests\Auth\ApiResetPasswordRequest;
use App\Http\Resources\Auth\AuthenticatedUserResource;
use App\Http\Resources\Auth\IssuedTokenResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    /**
     * Authenticate and issue a personal access token.
     */
    public function login(ApiLoginRequest $request, IssueApiToken $issueApiToken): IssuedTokenResource
    {
        $validated = $request->validated();

        $result = $issueApiToken->handle(
            email: (string) $validated['email'],
            password: (string) $validated['password'],
            deviceName: (string) ($validated['device_name'] ?? 'api-token'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return new IssuedTokenResource($result);
    }

    /**
     * Return the currently authenticated user profile and permissions.
     */
    public function me(Request $request): AuthenticatedUserResource
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['roles.permissions', 'permissions']);

        return new AuthenticatedUserResource($user);
    }

    /**
     * Revoke the current access token.
     */
    public function logout(Request $request, RevokeApiTokens $revokeApiTokens): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $revokeApiTokens->handle(
            user: $user,
            all: false,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([], 204);
    }

    /**
     * Revoke all access tokens for the authenticated user.
     */
    public function logoutAll(Request $request, RevokeApiTokens $revokeApiTokens): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $revokeApiTokens->handle(
            user: $user,
            all: true,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([], 204);
    }

    /**
     * Request a password reset link.
     */
    public function forgotPassword(
        ApiForgotPasswordRequest $request,
        SendPasswordResetLink $sendPasswordResetLink,
    ): JsonResponse {
        $sendPasswordResetLink->handle((string) $request->validated('email'));

        return response()->json([
            'message' => 'If an account matches that email address, a password reset link has been sent.',
        ]);
    }

    /**
     * Reset a password using a valid reset token.
     */
    public function resetPassword(
        ApiResetPasswordRequest $request,
        ResetUserPassword $resetUserPassword,
    ): JsonResponse {
        $validated = $request->validated();

        $resetUserPassword->handle(
            email: (string) $validated['email'],
            token: (string) $validated['token'],
            password: (string) $validated['password'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'message' => 'Your password has been reset.',
        ]);
    }

    /**
     * Change the authenticated user's password and revoke other tokens.
     */
    public function changePassword(
        ApiChangePasswordRequest $request,
        ChangeUserPassword $changeUserPassword,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $changeUserPassword->handle(
            user: $user,
            newPassword: (string) $request->validated('password'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'message' => 'Your password has been updated.',
        ]);
    }
}
