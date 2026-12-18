<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Student\Applications\ApplicationController;
use App\Http\Controllers\Api\V1\Student\Home\HomeController;
use App\Http\Controllers\Api\V1\Student\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Student\Profile\LeaderboardVisibilityController;
use App\Http\Controllers\Api\V1\Student\Profile\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\Student\Profile\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Student API: /api/v1/student/*
|--------------------------------------------------------------------------
| Registered in bootstrap/app.php behind auth:sanctum, active, password.changed, can:student.access and
| throttle:student-api. Every route also declares its own permission. Everything is scoped to the signed-in user.
*/

Route::get('/dashboard', [HomeController::class, 'dashboard'])
    ->middleware('can:student-dashboard.view')
    ->name('dashboard');

Route::get('/profile', [ProfileController::class, 'show'])
    ->middleware('can:student-profile.view')
    ->name('profile.show');

Route::patch('/profile', [ProfileController::class, 'update'])
    ->middleware('can:student-profile.update')
    ->name('profile.update');

Route::get('/notification-preferences', [NotificationPreferenceController::class, 'show'])
    ->middleware('can:student-profile.view')
    ->name('notification-preferences.show');

Route::put('/notification-preferences', [NotificationPreferenceController::class, 'update'])
    ->middleware('can:student-profile.update')
    ->name('notification-preferences.update');

Route::get('/leaderboard-visibility', [LeaderboardVisibilityController::class, 'show'])
    ->middleware('can:student-profile.view')
    ->name('leaderboard-visibility.show');

Route::put('/leaderboard-visibility', [LeaderboardVisibilityController::class, 'update'])
    ->middleware('can:student-profile.update')
    ->name('leaderboard-visibility.update');

Route::get('/applications', [ApplicationController::class, 'index'])
    ->middleware('can:student-payments.view')
    ->name('applications.index');

Route::prefix('applications/{reference}')->name('applications.')->group(function (): void {
    Route::get('/', [ApplicationController::class, 'show'])->middleware('can:student-payments.view')->name('show');
    Route::get('/cohorts', [ApplicationController::class, 'cohorts'])->middleware('can:student-cohorts.choose')->name('cohorts');
    Route::put('/cohort', [ApplicationController::class, 'chooseCohort'])->middleware('can:student-cohorts.choose')->name('cohort');
    Route::put('/code', [ApplicationController::class, 'applyCode'])->middleware('can:student-payments.create')->name('code.apply');
    Route::delete('/code', [ApplicationController::class, 'removeCode'])->middleware('can:student-payments.create')->name('code.remove');
    Route::post('/renew-hold', [ApplicationController::class, 'renewHold'])->middleware('can:student-payments.create')->name('renew-hold');
});

Route::post('/applications/{reference}/payments', [PaymentController::class, 'store'])
    ->middleware('can:student-payments.create')
    ->name('applications.payments.store');

Route::get('/payments', [PaymentController::class, 'index'])
    ->middleware('can:student-payments.view')
    ->name('payments.index');

Route::prefix('payments/{reference}')->name('payments.')->group(function (): void {
    Route::post('/transfer-made', [PaymentController::class, 'transferMade'])->middleware('can:student-payments.create')->name('transfer-made');
    Route::delete('/', [PaymentController::class, 'cancel'])->middleware('can:student-payments.create')->name('cancel');
    Route::get('/receipt', [PaymentController::class, 'receipt'])->middleware('can:student-payments.view')->name('receipt');
});
