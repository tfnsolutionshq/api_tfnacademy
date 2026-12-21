<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Applicant\Applications\ApplicationController;
use App\Http\Controllers\Api\V1\Applicant\Payments\CashClaimController;
use App\Http\Controllers\Api\V1\Applicant\Scholarship\ScholarshipController;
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

// Scholarship status and the aptitude test: the email or status token is checked on every call, including each autosave.
Route::prefix('applications/{reference}/scholarship')->name('scholarship.')->middleware('throttle:applicant-test')->group(function (): void {
    Route::get('/', [ScholarshipController::class, 'show'])->name('show');
    Route::post('/test/attempts', [ScholarshipController::class, 'start'])->name('test.start');
    Route::get('/test/attempts/{attempt}', [ScholarshipController::class, 'attempt'])->whereUuid('attempt')->name('test.attempt');
    Route::put('/test/attempts/{attempt}/answers/{question}', [ScholarshipController::class, 'answer'])->whereUuid(['attempt', 'question'])->name('test.answer');
    Route::post('/test/attempts/{attempt}/submit', [ScholarshipController::class, 'submit'])->whereUuid('attempt')->name('test.submit');
});
