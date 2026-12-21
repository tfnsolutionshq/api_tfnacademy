<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Student\Certificates\CertificateDownloadController;
use App\Http\Controllers\Api\V1\Student\Classroom\ClassroomAttachmentController;
use App\Http\Controllers\Api\V1\Student\Learn\StudentFileDownloadController;
use App\Http\Controllers\Api\V1\Student\Schedule\CalendarFeedDownloadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Student signed (unauthenticated) routes: /api/v1/student/*
|--------------------------------------------------------------------------
| Downloads that an <img>, <video> or <a> must fetch without a bearer header. Authorised by a time-limited URL signature
| bound to the user and enrolment it was issued to; the controller re-checks that the account is still active and
| permitted, and that the record is still the student's. Keep this file minimal.
*/

Route::get('/learn/items/{item}/file', StudentFileDownloadController::class)
    ->whereUuid('item')
    ->middleware(['signed', 'throttle:student-download'])
    ->name('learn.file');

// A classroom attachment, signed for the learner it was issued to; the controller re-checks account, permission and cohort.
Route::get('/classroom/posts/{post}/attachment', ClassroomAttachmentController::class)
    ->whereUuid('post')
    ->middleware(['signed', 'throttle:student-download'])
    ->name('classroom.attachment');

// A certificate PDF, signed for the learner it was issued to; the controller re-checks account, permission, ownership and
// that the certificate is still issued.
Route::get('/certificates/{certificate}/pdf', CertificateDownloadController::class)
    ->whereUuid('certificate')
    ->middleware(['signed', 'throttle:student-download'])
    ->name('certificates.pdf');

// The calendar subscription feed: a calendar app cannot send a bearer header or satisfy a signature that expires, so the
// URL carries a secret instead (stored only as a hash; see ManageCalendarFeed). Same 404 for every failure.
Route::get('/schedule/feeds/{token}.ics', CalendarFeedDownloadController::class)
    ->where('token', '[A-Za-z0-9_-]{43}')
    ->middleware('throttle:student-feed')
    ->name('schedule.feed');
