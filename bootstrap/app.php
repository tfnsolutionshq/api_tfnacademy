<?php

declare(strict_types=1);

use App\Enums\ApiErrorCode;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\RejectHoneypot;
use App\Http\Middleware\SecurityHeaders;
use App\Services\Alerts\GoogleChatAlerter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Spatie\Permission\Exceptions\UnauthorizedException as SpatieUnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Signed, short-lived file downloads: no bearer token, authorised by the signature (see AdminFileDownloadController).
            Route::middleware(['api'])
                ->prefix('api/v1/admin')
                ->name('admin.')
                ->group(base_path('routes/admin_signed.php'));

            // Admin API: every route requires a permission (`can:`) on top of the `admin.access` staff pass.
            Route::middleware(['api', 'auth:sanctum', 'active', 'password.changed', 'can:admin.access', 'throttle:admin-api'])
                ->prefix('api/v1/admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // Applicant API: people without an account; each route throttles itself.
            Route::middleware('api')
                ->prefix('api/v1/applicant')
                ->name('applicant.')
                ->group(base_path('routes/applicant.php'));

            // Signed student file downloads: no bearer token, authorised by the signature (see StudentFileDownloadController).
            Route::middleware(['api'])
                ->prefix('api/v1/student')
                ->name('student.signed.')
                ->group(base_path('routes/student_signed.php'));

            // Student API: a student's own records only; every route also requires its own permission.
            Route::middleware(['api', 'auth:sanctum', 'active', 'password.changed', 'can:student.access', 'throttle:student-api'])
                ->prefix('api/v1/student')
                ->name('student.')
                ->group(base_path('routes/student.php'));

            // Student state: the same, minus `password.changed`, so a required password change can be reported.
            Route::middleware(['api', 'auth:sanctum', 'active', 'can:student.access', 'throttle:student-api'])
                ->prefix('api/v1/student')
                ->name('student.')
                ->group(base_path('routes/student_state.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        $middleware->api(append: [
            SecurityHeaders::class,
        ]);

        // A switched-off feature must not answer before the permission check has.
        $middleware->appendToPriorityList(Authorize::class, EnsureFeatureEnabled::class);

        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
            'honeypot' => RejectHoneypot::class,
            'active' => EnsureActiveUser::class,
            'feature' => EnsureFeatureEnabled::class,
            'password.changed' => EnsurePasswordChanged::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Unexpected errors also go to Google Chat. Validation, 404 and permission errors are never reported.
        $exceptions->report(function (Throwable $e): void {
            app(GoogleChatAlerter::class)->exception($e);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
                'code' => ApiErrorCode::ValidationFailed->value,
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Unauthenticated.',
                'errors' => (object) [],
                'code' => ApiErrorCode::Unauthenticated->value,
            ], 401);
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException|SpatieUnauthorizedException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'This action is unauthorized.',
                'errors' => (object) [],
                'code' => ApiErrorCode::Forbidden->value,
            ], 403);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Resource not found.',
                'errors' => (object) [],
                'code' => ApiErrorCode::NotFound->value,
            ], 404);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => 'Too many requests. Please try again shortly.',
                'errors' => (object) [],
                'code' => ApiErrorCode::TooManyRequests->value,
            ], 429, $e->getHeaders());
        });

        $exceptions->render(function (ConflictHttpException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Conflict.',
                'errors' => (object) [],
                'code' => ApiErrorCode::Conflict->value,
            ], 409);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = $e->getStatusCode();
            $code = match ($status) {
                400 => ApiErrorCode::BadRequest,
                401 => ApiErrorCode::Unauthenticated,
                403 => ApiErrorCode::Forbidden,
                404 => ApiErrorCode::NotFound,
                409 => ApiErrorCode::Conflict,
                422 => ApiErrorCode::ValidationFailed,
                429 => ApiErrorCode::TooManyRequests,
                default => ApiErrorCode::InternalError,
            };

            return response()->json([
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Request could not be processed.',
                'errors' => (object) [],
                'code' => $code->value,
            ], $status, $e->getHeaders());
        });

        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            if ((bool) config('app.debug')) {
                return null;
            }

            return response()->json([
                'message' => 'An unexpected error occurred.',
                'errors' => (object) [],
                'code' => ApiErrorCode::InternalError->value,
            ], 500);
        });
    })->create();
