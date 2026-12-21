<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Student\Applications\ApplicationController;
use App\Http\Controllers\Api\V1\Student\Certificates\CertificateController;
use App\Http\Controllers\Api\V1\Student\Classroom\ClassroomController;
use App\Http\Controllers\Api\V1\Student\Home\HomeController;
use App\Http\Controllers\Api\V1\Student\Learn\LearnController;
use App\Http\Controllers\Api\V1\Student\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Student\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Student\Profile\LeaderboardVisibilityController;
use App\Http\Controllers\Api\V1\Student\Profile\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\Student\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Student\Progress\ProgressController;
use App\Http\Controllers\Api\V1\Student\Quiz\QuizController;
use App\Http\Controllers\Api\V1\Student\Schedule\CalendarFeedController;
use App\Http\Controllers\Api\V1\Student\Schedule\ScheduleController;
use App\Http\Controllers\Api\V1\Student\Scholarship\ScholarshipApplicationController;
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

Route::prefix('learn')->name('learn.')->group(function (): void {
    Route::get('/modules', [LearnController::class, 'modules'])->middleware('can:student-courses.view')->name('modules');

    Route::prefix('items/{item}')->whereUuid('item')->name('items.')->group(function (): void {
        Route::get('/', [LearnController::class, 'show'])->middleware('can:student-courses.view')->name('show');
        Route::post('/complete', [LearnController::class, 'complete'])->middleware('can:student-courses.complete')->name('complete');
        Route::get('/submission', [LearnController::class, 'submission'])->middleware('can:student-assignments.view')->name('submission.show');
        Route::put('/submission', [LearnController::class, 'submit'])->middleware('can:student-assignments.submit')->name('submission.submit');
        Route::post('/quiz/attempts', [QuizController::class, 'start'])->middleware('can:student-quizzes.attempt')->name('quiz.start');
    });

    Route::prefix('quiz-attempts/{attempt}')->whereUuid('attempt')->name('quiz-attempts.')->group(function (): void {
        Route::get('/', [QuizController::class, 'show'])->middleware('can:student-quizzes.view')->name('show');
        Route::put('/answers/{question}', [QuizController::class, 'answer'])->whereUuid('question')->middleware('can:student-quizzes.attempt')->name('answer');
        Route::post('/submit', [QuizController::class, 'submit'])->middleware('can:student-quizzes.attempt')->name('submit');
    });
});

Route::prefix('schedule')->name('schedule.')->group(function (): void {
    Route::get('/upcoming', [ScheduleController::class, 'upcoming'])->middleware('can:student-schedule.view')->name('upcoming');
    Route::get('/past', [ScheduleController::class, 'past'])->middleware('can:student-schedule.view')->name('past');
    Route::get('/attendance-summary', [ScheduleController::class, 'summary'])->middleware('can:student-schedule.view')->name('attendance-summary');
    Route::get('/sessions/{session}', [ScheduleController::class, 'show'])->whereUuid('session')->middleware('can:student-schedule.view')->name('sessions.show');
    Route::get('/sessions/{session}/calendar', [ScheduleController::class, 'calendar'])->whereUuid('session')->middleware('can:student-schedule.view')->name('sessions.calendar');
    Route::get('/feed', [CalendarFeedController::class, 'show'])->middleware('can:student-schedule.view')->name('feed.show');
    Route::post('/feed', [CalendarFeedController::class, 'store'])->middleware('can:student-schedule.view')->name('feed.store');
    Route::delete('/feed', [CalendarFeedController::class, 'destroy'])->middleware('can:student-schedule.view')->name('feed.destroy');
});

Route::get('/progress', [ProgressController::class, 'show'])->middleware('can:student-achievements.view')->name('progress.show');
Route::get('/leaderboard', [ProgressController::class, 'leaderboard'])->middleware('can:student-achievements.view')->name('leaderboard.show');
Route::get('/certificates', [CertificateController::class, 'index'])->middleware('can:student-certificates.view')->name('certificates.index');
Route::get('/certificates/{certificate}', [CertificateController::class, 'show'])->whereUuid('certificate')->middleware('can:student-certificates.view')->name('certificates.show');

Route::prefix('classroom')->name('classroom.')->group(function (): void {
    Route::get('/posts', [ClassroomController::class, 'index'])->middleware('can:student-classroom.view')->name('posts.index');
    Route::post('/posts', [ClassroomController::class, 'store'])->middleware(['can:student-classroom.post', 'throttle:student-classroom-post', 'throttle:student-uploads'])->name('posts.store');
    Route::get('/posts/{post}', [ClassroomController::class, 'show'])->whereUuid('post')->middleware('can:student-classroom.view')->name('posts.show');
    Route::delete('/posts/{post}', [ClassroomController::class, 'destroy'])->whereUuid('post')->middleware('can:student-classroom.post')->name('posts.destroy');
    Route::get('/posts/{post}/replies', [ClassroomController::class, 'replies'])->whereUuid('post')->middleware('can:student-classroom.view')->name('posts.replies.index');
    Route::post('/posts/{post}/replies', [ClassroomController::class, 'reply'])->whereUuid('post')->middleware(['can:student-classroom.post', 'throttle:student-classroom-post', 'throttle:student-uploads'])->name('posts.replies.store');
    Route::put('/posts/{post}/like', [ClassroomController::class, 'like'])->whereUuid('post')->middleware('can:student-classroom.like')->name('posts.like');
    Route::delete('/posts/{post}/like', [ClassroomController::class, 'unlike'])->whereUuid('post')->middleware('can:student-classroom.like')->name('posts.unlike');
});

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
    Route::put('/code', [ApplicationController::class, 'applyCode'])->middleware(['can:student-payments.create', 'throttle:student-payments'])->name('code.apply');
    Route::delete('/code', [ApplicationController::class, 'removeCode'])->middleware(['can:student-payments.create', 'throttle:student-payments'])->name('code.remove');
    Route::post('/renew-hold', [ApplicationController::class, 'renewHold'])->middleware(['can:student-payments.create', 'throttle:student-payments'])->name('renew-hold');
});

Route::post('/applications/{reference}/payments', [PaymentController::class, 'store'])
    ->middleware(['can:student-payments.create', 'throttle:student-payments'])
    ->name('applications.payments.store');

Route::get('/payments', [PaymentController::class, 'index'])
    ->middleware('can:student-payments.view')
    ->name('payments.index');

Route::prefix('payments/{reference}')->name('payments.')->group(function (): void {
    Route::post('/transfer-made', [PaymentController::class, 'transferMade'])->middleware(['can:student-payments.create', 'throttle:student-payments'])->name('transfer-made');
    Route::delete('/', [PaymentController::class, 'cancel'])->middleware(['can:student-payments.create', 'throttle:student-payments'])->name('cancel');
    Route::get('/receipt', [PaymentController::class, 'receipt'])->middleware('can:student-payments.view')->name('receipt');
});

// Scholarship applications and the aptitude test (own applications only).
Route::get('/scholarship-applications', [ScholarshipApplicationController::class, 'index'])
    ->middleware('can:student-scholarships.view')
    ->name('scholarship-applications.index');

Route::prefix('scholarship-applications/{reference}')->name('scholarship-applications.')->group(function (): void {
    Route::get('/', [ScholarshipApplicationController::class, 'show'])->middleware('can:student-scholarships.view')->name('show');
    Route::post('/test/attempts', [ScholarshipApplicationController::class, 'start'])->middleware('can:student-scholarships.take-test')->name('test.start');
    Route::get('/test/attempts/{attempt}', [ScholarshipApplicationController::class, 'attempt'])->middleware('can:student-scholarships.view')->whereUuid('attempt')->name('test.attempt');
    Route::put('/test/attempts/{attempt}/answers/{question}', [ScholarshipApplicationController::class, 'answer'])->middleware('can:student-scholarships.take-test')->whereUuid(['attempt', 'question'])->name('test.answer');
    Route::post('/test/attempts/{attempt}/submit', [ScholarshipApplicationController::class, 'submit'])->middleware('can:student-scholarships.take-test')->whereUuid('attempt')->name('test.submit');
});

Route::prefix('notifications')->name('notifications.')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->middleware('can:student-notifications.view')->name('index');
    Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->middleware('can:student-notifications.view')->name('unread-count');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->middleware('can:student-notifications.update')->name('read-all');
    Route::post('/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->middleware('can:student-notifications.update')->name('read');
});
