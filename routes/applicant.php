<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Applicant\Applications\ApplicationController;
use App\Http\Controllers\Api\V1\Applicant\Payments\CashClaimController;
use App\Http\Controllers\Api\V1\Applicant\Waitlist\WaitlistController;
use Illuminate\Support\Facades\Route;

// People without an account. Registered in bootstrap/app.php under `api/v1/applicant`. No login; throttle every route.
Route::post('/waitlist', [WaitlistController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->name('waitlist.store');

// Application tracker: the application's email or status token is checked on every call.
Route::prefix('applications/{reference}')->name('applications.')->middleware('throttle:applicant-tracker')->group(function (): void {
    Route::get('/', [ApplicationController::class, 'show'])->name('show');
    Route::get('/cohorts', [ApplicationController::class, 'cohorts'])->name('cohorts');
    Route::put('/cohort', [ApplicationController::class, 'chooseCohort'])->name('cohort');
    Route::put('/code', [ApplicationController::class, 'applyCode'])->name('code.apply');
    Route::delete('/code', [ApplicationController::class, 'removeCode'])->name('code.remove');
    Route::post('/renew-hold', [ApplicationController::class, 'renewHold'])->name('renew-hold');
    Route::post('/payments', [CashClaimController::class, 'store'])->name('payments.store');
    Route::delete('/payments/{paymentReference}', [CashClaimController::class, 'destroy'])->name('payments.cancel');
});
