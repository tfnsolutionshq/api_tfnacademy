<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\ActivityController;
use App\Http\Controllers\Api\V1\Admin\FileController;
use App\Http\Controllers\Api\V1\Admin\NotificationController;
use App\Http\Controllers\Api\V1\Admin\PingController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\StaffController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin API  (/api/v1/admin/*, route names `admin.*`)
|--------------------------------------------------------------------------
| Registered in bootstrap/app.php with: api + auth:sanctum + active + password.changed
| + can:admin.access (staff pass) + throttle:admin-api.
|
| RULE: every route below must declare its own permission with `->middleware('can:...')`
| (enforced by tests/Feature/Admin/AdminRouteInventoryTest.php).
*/

Route::get('/ping', PingController::class)
    ->middleware('can:admin.access')
    ->name('ping');

// Activity log
Route::get('/activity', [ActivityController::class, 'index'])
    ->middleware('can:audit-logs.view-any')
    ->name('activity.index');

// Own notifications (permission: the staff pass only; data is always scoped to the caller)
Route::prefix('notifications')->name('notifications.')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])
        ->middleware('can:admin.access')
        ->name('index');
    Route::post('/read-all', [NotificationController::class, 'markAllRead'])
        ->middleware('can:admin.access')
        ->name('read-all');
    Route::post('/{notification}/read', [NotificationController::class, 'markRead'])
        ->whereUuid('notification')
        ->middleware('can:admin.access')
        ->name('read');
});

// Files (private storage, signed downloads)
Route::prefix('files')->name('files.')->group(function (): void {
    Route::get('/', [FileController::class, 'index'])
        ->middleware('can:media.view-any')
        ->name('index');
    Route::post('/', [FileController::class, 'store'])
        ->middleware('can:media.upload')
        ->name('store');
    Route::get('/{media}', [FileController::class, 'show'])
        ->whereUuid('media')
        ->middleware('can:media.view-any')
        ->name('show');
    Route::delete('/{media}', [FileController::class, 'destroy'])
        ->whereUuid('media')
        ->middleware('can:media.delete')
        ->name('destroy');
});

// Settings (profile, branding, feature flags)
Route::get('/settings', [SettingsController::class, 'show'])
    ->middleware('can:settings.view')
    ->name('settings.show');
Route::put('/settings', [SettingsController::class, 'update'])
    ->middleware('can:settings.update')
    ->name('settings.update');

// Roles and permission matrix
Route::get('/permission-matrix', [RoleController::class, 'matrix'])
    ->middleware('can:roles.view-any')
    ->name('roles.matrix');
Route::prefix('roles')->name('roles.')->group(function (): void {
    Route::get('/', [RoleController::class, 'index'])
        ->middleware('can:roles.view-any')
        ->name('index');
    Route::post('/', [RoleController::class, 'store'])
        ->middleware('can:roles.create')
        ->name('store');
    Route::get('/{role}', [RoleController::class, 'show'])
        ->whereUuid('role')
        ->middleware('can:roles.view')
        ->name('show');
    Route::put('/{role}/matrix', [RoleController::class, 'updateMatrix'])
        ->whereUuid('role')
        ->middleware('can:roles.assign-permissions')
        ->name('matrix.update');
});

// Staff accounts
Route::prefix('staff')->name('staff.')->group(function (): void {
    Route::get('/', [StaffController::class, 'index'])
        ->middleware('can:users.view-any')
        ->name('index');
    Route::post('/', [StaffController::class, 'store'])
        ->middleware('can:users.create')
        ->name('store');
    Route::get('/{staff}', [StaffController::class, 'show'])
        ->whereUuid('staff')
        ->middleware('can:view,staff')
        ->name('show');
    Route::patch('/{staff}', [StaffController::class, 'update'])
        ->whereUuid('staff')
        ->middleware('can:update,staff')
        ->name('update');
    Route::post('/{staff}/deactivate', [StaffController::class, 'deactivate'])
        ->whereUuid('staff')
        ->middleware('can:update,staff')
        ->name('deactivate');
    Route::post('/{staff}/activate', [StaffController::class, 'activate'])
        ->whereUuid('staff')
        ->middleware('can:update,staff')
        ->name('activate');
    Route::put('/{staff}/roles', [StaffController::class, 'syncRoles'])
        ->whereUuid('staff')
        ->middleware('can:assignRoles,staff')
        ->name('roles.sync');
    Route::delete('/{staff}', [StaffController::class, 'destroy'])
        ->whereUuid('staff')
        ->middleware('can:delete,staff')
        ->name('destroy');
});
