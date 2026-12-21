<?php

declare(strict_types=1);

use App\Enums\ContentCollection;
use App\Enums\ReportType;
use App\Http\Controllers\Api\V1\Admin\ActivityController;
use App\Http\Controllers\Api\V1\Admin\Admissions\AdmissionsController;
use App\Http\Controllers\Api\V1\Admin\Certificates\CertificateController;
use App\Http\Controllers\Api\V1\Admin\Classrooms\ClassroomPostController;
use App\Http\Controllers\Api\V1\Admin\Cohorts\CohortController;
use App\Http\Controllers\Api\V1\Admin\Cohorts\FacilitatorController;
use App\Http\Controllers\Api\V1\Admin\Cohorts\MemberController;
use App\Http\Controllers\Api\V1\Admin\Content\BlogCategoryController;
use App\Http\Controllers\Api\V1\Admin\Content\ContentController;
use App\Http\Controllers\Api\V1\Admin\Content\TalentConsentController;
use App\Http\Controllers\Api\V1\Admin\Content\VideoCategoryController;
use App\Http\Controllers\Api\V1\Admin\Facilitators\FacilitatorController as PeopleFacilitatorController;
use App\Http\Controllers\Api\V1\Admin\FileController;
use App\Http\Controllers\Api\V1\Admin\Finance\FinanceController;
use App\Http\Controllers\Api\V1\Admin\Finance\PaymentController;
use App\Http\Controllers\Api\V1\Admin\Finance\PaymentExportController;
use App\Http\Controllers\Api\V1\Admin\Finance\PromoCodeController;
use App\Http\Controllers\Api\V1\Admin\Hub\HubBookingController;
use App\Http\Controllers\Api\V1\Admin\Hub\HubSpaceController;
use App\Http\Controllers\Api\V1\Admin\Inbox\InboxController;
use App\Http\Controllers\Api\V1\Admin\IntegrationController;
use App\Http\Controllers\Api\V1\Admin\Learning\LearningContentController;
use App\Http\Controllers\Api\V1\Admin\Learning\SubmissionController;
use App\Http\Controllers\Api\V1\Admin\NotificationController;
use App\Http\Controllers\Api\V1\Admin\Notifications\TemplateController;
use App\Http\Controllers\Api\V1\Admin\PingController;
use App\Http\Controllers\Api\V1\Admin\Programmes\CertificationController;
use App\Http\Controllers\Api\V1\Admin\Programmes\ProgrammeCategoryController;
use App\Http\Controllers\Api\V1\Admin\Programmes\ProgrammeContentController;
use App\Http\Controllers\Api\V1\Admin\Programmes\ProgrammeController;
use App\Http\Controllers\Api\V1\Admin\Quizzes\QuizController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\Scholarships\AptitudeQuestionController;
use App\Http\Controllers\Api\V1\Admin\Scholarships\AptitudeTestSettingsController;
use App\Http\Controllers\Api\V1\Admin\Scholarships\ScholarshipApplicationController;
use App\Http\Controllers\Api\V1\Admin\Sessions\SessionController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\StaffController;
use App\Http\Controllers\Api\V1\Admin\StandardFeeController;
use App\Http\Controllers\Api\V1\Admin\Students\StudentController;
use App\Http\Controllers\Api\V1\Admin\Waitlist\WaitlistController;
use App\Models\InboxRequest;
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
        ->middleware(['can:media.upload', 'throttle:admin-uploads'])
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

// Standard fee: used when neither the cohort nor the programme has its own price
Route::get('/standard-fee', [StandardFeeController::class, 'show'])
    ->middleware('can:settings.view')
    ->name('standard-fee.show');
Route::put('/standard-fee', [StandardFeeController::class, 'update'])
    ->middleware('can:settings.update')
    ->name('standard-fee.update');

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
    Route::post('/{staff}/resend-invite', [StaffController::class, 'resendInvite'])
        ->whereUuid('staff')
        ->middleware('can:update,staff')
        ->name('resend-invite');
    Route::put('/{staff}/roles', [StaffController::class, 'syncRoles'])
        ->whereUuid('staff')
        ->middleware('can:assignRoles,staff')
        ->name('roles.sync');
    Route::delete('/{staff}', [StaffController::class, 'destroy'])
        ->whereUuid('staff')
        ->middleware('can:delete,staff')
        ->name('destroy');
});

// Programme reference data
Route::get('/programme-categories', [ProgrammeController::class, 'categories'])
    ->middleware('can:programmes.view-any')
    ->name('programme-categories.index');
Route::post('/programme-categories', [ProgrammeCategoryController::class, 'store'])
    ->middleware('can:programme-categories.manage')
    ->name('programme-categories.store');
Route::patch('/programme-categories/{programmeCategory}', [ProgrammeCategoryController::class, 'update'])
    ->whereUuid('programmeCategory')
    ->middleware('can:programme-categories.manage')
    ->name('programme-categories.update');
Route::delete('/programme-categories/{programmeCategory}', [ProgrammeCategoryController::class, 'destroy'])
    ->whereUuid('programmeCategory')
    ->middleware('can:programme-categories.manage')
    ->name('programme-categories.destroy');
Route::get('/certifications', [ProgrammeController::class, 'certifications'])
    ->middleware('can:programmes.view-any')
    ->name('certifications.index');
Route::post('/certifications', [CertificationController::class, 'store'])
    ->middleware('can:programmes.create')
    ->name('certifications.store');
Route::prefix('certifications/{certification}')->whereUuid('certification')->name('certifications.')->group(function (): void {
    Route::get('/', [CertificationController::class, 'show'])
        ->middleware('can:programmes.view')
        ->name('show');
    Route::patch('/', [CertificationController::class, 'update'])
        ->middleware('can:programmes.update')
        ->name('update');
    Route::delete('/', [CertificationController::class, 'destroy'])
        ->middleware('can:programmes.delete')
        ->name('destroy');
});

// Programmes
Route::prefix('programmes')->name('programmes.')->group(function (): void {
    Route::get('/', [ProgrammeController::class, 'index'])
        ->middleware('can:programmes.view-any')
        ->name('index');
    Route::post('/', [ProgrammeController::class, 'store'])
        ->middleware('can:programmes.create')
        ->name('store');

    Route::prefix('{programme}')->whereUuid(['programme', 'level', 'version', 'module', 'item', 'question'])->scopeBindings()->group(function (): void {
        Route::get('/', [ProgrammeController::class, 'show'])
            ->middleware('can:programmes.view')
            ->name('show');
        Route::patch('/', [ProgrammeController::class, 'update'])
            ->middleware('can:programmes.update')
            ->name('update');
        Route::delete('/', [ProgrammeController::class, 'destroy'])
            ->middleware('can:programmes.delete')
            ->name('destroy');
        Route::put('/status', [ProgrammeController::class, 'status'])
            ->middleware('can:programmes.publish')
            ->name('status');
        Route::post('/publish-version', [ProgrammeController::class, 'publishVersion'])
            ->middleware('can:programmes.publish')
            ->name('publish-version');
        Route::get('/versions', [ProgrammeController::class, 'versions'])
            ->middleware('can:programmes.view')
            ->name('versions.index');
        Route::get('/versions/{version}', [ProgrammeController::class, 'version'])
            ->middleware('can:programmes.view')
            ->name('versions.show');
        Route::put('/curriculum', [ProgrammeContentController::class, 'curriculum'])
            ->middleware('can:programmes.update')
            ->name('curriculum');
        Route::put('/levels/{level}/modules/order', [ProgrammeContentController::class, 'reorderModules'])
            ->middleware('can:programmes.update')
            ->name('modules.reorder');
        Route::prefix('/levels/{level}/modules/{module}')->name('learning.')->group(function (): void {
            Route::patch('/', [LearningContentController::class, 'updateModule'])
                ->middleware('can:programmes.update')
                ->name('module.update');
            Route::get('/items', [LearningContentController::class, 'index'])
                ->middleware('can:programmes.view')
                ->name('items.index');
            Route::post('/items', [LearningContentController::class, 'store'])
                ->middleware('can:programmes.update')
                ->name('items.store');
            Route::put('/items/order', [LearningContentController::class, 'reorder'])
                ->middleware('can:programmes.update')
                ->name('items.reorder');
            Route::patch('/items/{item}', [LearningContentController::class, 'update'])
                ->middleware('can:programmes.update')
                ->name('items.update');
            Route::delete('/items/{item}', [LearningContentController::class, 'destroy'])
                ->middleware('can:programmes.update')
                ->name('items.destroy');
            Route::post('/items/{item}/publish', [LearningContentController::class, 'publish'])
                ->middleware('can:programmes.update')
                ->name('items.publish');
            Route::post('/items/{item}/unpublish', [LearningContentController::class, 'unpublish'])
                ->middleware('can:programmes.update')
                ->name('items.unpublish');
            Route::get('/items/{item}/quiz', [QuizController::class, 'show'])
                ->middleware('can:programmes.view')
                ->name('items.quiz.show');
            Route::put('/items/{item}/quiz', [QuizController::class, 'update'])
                ->middleware('can:programmes.update')
                ->name('items.quiz.update');
            Route::post('/items/{item}/quiz/questions', [QuizController::class, 'storeQuestion'])
                ->middleware('can:programmes.update')
                ->name('items.quiz.questions.store');
            Route::put('/items/{item}/quiz/questions/order', [QuizController::class, 'reorder'])
                ->middleware('can:programmes.update')
                ->name('items.quiz.questions.reorder');
            Route::put('/items/{item}/quiz/questions/{question}', [QuizController::class, 'updateQuestion'])
                ->middleware('can:programmes.update')
                ->name('items.quiz.questions.update');
            Route::delete('/items/{item}/quiz/questions/{question}', [QuizController::class, 'destroyQuestion'])
                ->middleware('can:programmes.update')
                ->name('items.quiz.questions.destroy');
        });
        Route::put('/certifications', [ProgrammeContentController::class, 'certifications'])
            ->middleware('can:programmes.update')
            ->name('certifications');
        Route::put('/tags', [ProgrammeContentController::class, 'tags'])
            ->middleware('can:programmes.update')
            ->name('tags');
        Route::put('/tools', [ProgrammeContentController::class, 'tools'])
            ->middleware('can:programmes.update')
            ->name('tools');
        Route::put('/website', [ProgrammeContentController::class, 'website'])
            ->middleware('can:programmes.update')
            ->name('website');
        Route::post('/preview', [ProgrammeContentController::class, 'preview'])
            ->middleware('can:programmes.update')
            ->name('preview');
    });
});

// Students
Route::prefix('students')->name('students.')->group(function (): void {
    Route::get('/', [StudentController::class, 'index'])
        ->middleware('can:students.view-any')
        ->name('index');
    Route::post('/', [StudentController::class, 'store'])
        ->middleware('can:students.create')
        ->name('store');

    Route::prefix('{student}')->whereUuid('student')->group(function (): void {
        Route::get('/', [StudentController::class, 'show'])
            ->middleware('can:students.view')
            ->name('show');
        Route::post('/enrolments', [StudentController::class, 'enrol'])
            ->middleware(['can:students.update', 'can:cohorts.manage-seats'])
            ->name('enrolments.store');
        Route::post('/reset-password', [StudentController::class, 'resetPassword'])
            ->middleware('can:students.update')
            ->name('reset-password');
        Route::post('/activate', [StudentController::class, 'activate'])
            ->middleware('can:students.update')
            ->name('activate');
        Route::post('/deactivate', [StudentController::class, 'deactivate'])
            ->middleware('can:students.update')
            ->name('deactivate');
    });
});

// Facilitators. `{instructor}` because `{facilitator}` is already a plain id on the cohort routes.
Route::prefix('facilitators')->name('facilitators.')->group(function (): void {
    Route::get('/', [PeopleFacilitatorController::class, 'index'])
        ->middleware('can:facilitators.view-any')
        ->name('index');
    Route::post('/', [PeopleFacilitatorController::class, 'store'])
        ->middleware('can:facilitators.create')
        ->name('store');

    Route::prefix('{instructor}')->whereUuid('instructor')->group(function (): void {
        Route::get('/', [PeopleFacilitatorController::class, 'show'])
            ->middleware('can:facilitators.view')
            ->name('show');
        Route::post('/resend-invite', [PeopleFacilitatorController::class, 'resendInvite'])
            ->middleware('can:facilitators.update')
            ->name('resend-invite');
        Route::post('/activate', [PeopleFacilitatorController::class, 'activate'])
            ->middleware('can:facilitators.update')
            ->name('activate');
        Route::post('/deactivate', [PeopleFacilitatorController::class, 'deactivate'])
            ->middleware('can:facilitators.update')
            ->name('deactivate');
        Route::post('/assignments', [PeopleFacilitatorController::class, 'assign'])
            ->middleware(['can:facilitators.update', 'can:cohorts.update'])
            ->name('assignments.store');
    });
});

// Cohorts, their facilitators, members and sessions
Route::prefix('cohorts')->name('cohorts.')->group(function (): void {
    Route::get('/', [CohortController::class, 'index'])
        ->middleware('can:cohorts.view-any')
        ->name('index');
    Route::post('/', [CohortController::class, 'store'])
        ->middleware('can:cohorts.create')
        ->name('store');

    Route::prefix('{cohort}')->whereUuid(['cohort', 'facilitator', 'enrolment', 'session', 'classroomPost'])->group(function (): void {
        Route::get('/', [CohortController::class, 'show'])
            ->middleware('can:cohorts.view')
            ->name('show');
        Route::patch('/', [CohortController::class, 'update'])
            ->middleware('can:cohorts.update')
            ->name('update');
        Route::delete('/', [CohortController::class, 'destroy'])
            ->middleware('can:cohorts.delete')
            ->name('destroy');

        foreach (['open', 'close', 'start', 'complete'] as $step) {
            Route::post("/{$step}", [CohortController::class, $step])
                ->middleware('can:cohorts.update')
                ->name($step);
        }

        Route::post('/facilitators', [FacilitatorController::class, 'store'])
            ->middleware('can:cohorts.update')
            ->name('facilitators.store');
        Route::delete('/facilitators/{facilitator}', [FacilitatorController::class, 'destroy'])
            ->middleware('can:cohorts.update')
            ->name('facilitators.destroy');

        // Classroom (the cohort is the classroom)
        Route::prefix('classroom/posts')->name('classroom.posts.')->scopeBindings()->group(function (): void {
            Route::get('/', [ClassroomPostController::class, 'index'])
                ->middleware('can:classrooms.view-any')
                ->name('index');
            Route::post('/', [ClassroomPostController::class, 'store'])
                ->middleware(['can:classrooms.post', 'throttle:admin-uploads'])
                ->name('store');
            Route::post('/{classroomPost}/like', [ClassroomPostController::class, 'like'])
                ->middleware('can:classrooms.like')
                ->name('like');
            Route::post('/{classroomPost}/pin', [ClassroomPostController::class, 'pin'])
                ->middleware('can:classrooms.pin')
                ->name('pin');
            Route::post('/{classroomPost}/unpin', [ClassroomPostController::class, 'unpin'])
                ->middleware('can:classrooms.pin')
                ->name('unpin');
            Route::delete('/{classroomPost}', [ClassroomPostController::class, 'destroy'])
                ->middleware('can:classrooms.remove')
                ->name('destroy');
        });

        Route::get('/members', [MemberController::class, 'index'])
            ->middleware('can:enrolments.view-any')
            ->name('members.index');
        // Not scoped to {cohort}: repeating a completed move must succeed (checked in the action).
        Route::post('/members/{enrolment}/move', [MemberController::class, 'move'])
            ->middleware('can:cohorts.manage-seats')
            ->name('members.move');

        Route::get('/sessions', [SessionController::class, 'index'])
            ->middleware('can:sessions.view-any')
            ->name('sessions.index');
        Route::post('/sessions', [SessionController::class, 'store'])
            ->middleware('can:sessions.create')
            ->name('sessions.store');

        Route::prefix('sessions/{session}')->name('sessions.')->scopeBindings()->group(function (): void {
            Route::get('/', [SessionController::class, 'show'])
                ->middleware('can:sessions.view')
                ->name('show');
            Route::patch('/', [SessionController::class, 'update'])
                ->middleware('can:sessions.update')
                ->name('update');
            Route::delete('/', [SessionController::class, 'destroy'])
                ->middleware('can:sessions.delete')
                ->name('destroy');
            Route::put('/attendance', [SessionController::class, 'attendance'])
                ->middleware('can:sessions.record-attendance')
                ->name('attendance');
        });
    });
});

// Admissions queue management
Route::get('/waitlist', [WaitlistController::class, 'index'])
    ->middleware('can:applications.view-any')
    ->name('waitlist.index');

Route::prefix('admissions')->name('admissions.')->group(function (): void {
    Route::get('/awaiting-payment', [AdmissionsController::class, 'awaitingPayment'])
        ->middleware('can:applications.view-any')
        ->name('awaiting-payment');
    Route::get('/allocation-queue', [AdmissionsController::class, 'allocationQueue'])
        ->middleware('can:applications.view-any')
        ->name('allocation-queue');

    Route::prefix('{application}')->whereUuid('application')->group(function (): void {
        Route::post('/allocate', [AdmissionsController::class, 'allocate'])
            ->middleware('can:cohorts.manage-seats')
            ->name('allocate');
        Route::post('/reassign-cohort', [AdmissionsController::class, 'reassignCohort'])
            ->middleware('can:cohorts.manage-seats')
            ->name('reassign-cohort');
        Route::post('/remind', [AdmissionsController::class, 'remind'])
            ->middleware('can:applications.update')
            ->name('remind');
        Route::post('/renew-hold', [AdmissionsController::class, 'renewHold'])
            ->middleware('can:cohorts.manage-seats')
            ->name('renew-hold');
        Route::post('/collect-cash', [AdmissionsController::class, 'collectCash'])
            ->middleware('can:payments.record-cash')
            ->name('collect-cash');
        Route::post('/mark-transfer-paid', [AdmissionsController::class, 'markTransferPaid'])
            ->middleware('can:payments.confirm-transfer')
            ->name('mark-transfer-paid');
    });
});

// Scholarship applications
Route::prefix('scholarship-applications')->name('scholarship-applications.')->group(function (): void {
    Route::get('/', [ScholarshipApplicationController::class, 'index'])
        ->middleware('can:scholarship-applications.view-any')
        ->name('index');

    Route::prefix('{application}')->whereUuid('application')->group(function (): void {
        Route::get('/', [ScholarshipApplicationController::class, 'show'])
            ->middleware('can:scholarship-applications.view')
            ->name('show');
        Route::post('/send-test', [ScholarshipApplicationController::class, 'sendTest'])
            ->middleware('can:scholarship-applications.review')
            ->name('send-test');
        Route::post('/score', [ScholarshipApplicationController::class, 'score'])
            ->middleware('can:scholarship-applications.review')
            ->name('score');
        Route::post('/award', [ScholarshipApplicationController::class, 'award'])
            ->middleware('can:scholarship-applications.decide')
            ->name('award');
        Route::post('/decline', [ScholarshipApplicationController::class, 'decline'])
            ->middleware('can:scholarship-applications.decide')
            ->name('decline');
    });
});

// TFN Hub
Route::prefix('hub')->name('hub.')->middleware('feature:hub')->group(function (): void {
    Route::get('/overview', [HubSpaceController::class, 'overview'])
        ->middleware('can:hub-bookings.view-any')
        ->name('overview');
    Route::get('/hours', [HubSpaceController::class, 'hours'])
        ->middleware('can:hub-bookings.view-any')
        ->name('hours.show');
    Route::put('/hours', [HubSpaceController::class, 'updateHours'])
        ->middleware('can:hub-spaces.manage')
        ->name('hours.update');
    Route::get('/spaces', [HubSpaceController::class, 'index'])
        ->middleware('can:hub-bookings.view-any')
        ->name('spaces.index');
    Route::patch('/spaces/{space}', [HubSpaceController::class, 'update'])
        ->whereUuid('space')
        ->middleware('can:hub-spaces.manage')
        ->name('spaces.update');
    Route::put('/spaces/{space}/rates', [HubSpaceController::class, 'rates'])
        ->whereUuid('space')
        ->middleware('can:hub-pricing.manage')
        ->name('spaces.rates');

    Route::get('/bookings', [HubBookingController::class, 'index'])
        ->middleware('can:hub-bookings.view-any')
        ->name('bookings.index');
    Route::post('/bookings', [HubBookingController::class, 'store'])
        ->middleware('can:hub-bookings.create')
        ->name('bookings.store');

    Route::prefix('bookings/{booking}')->whereUuid('booking')->name('bookings.')->group(function (): void {
        Route::get('/', [HubBookingController::class, 'show'])
            ->middleware('can:hub-bookings.view')
            ->name('show');
        Route::post('/confirm', [HubBookingController::class, 'confirm'])
            ->middleware('can:hub-bookings.confirm')
            ->name('confirm');
        Route::post('/decline', [HubBookingController::class, 'decline'])
            ->middleware('can:hub-bookings.cancel')
            ->name('decline');
        Route::post('/check-in', [HubBookingController::class, 'checkIn'])
            ->middleware('can:hub-bookings.confirm')
            ->name('check-in');
        Route::post('/complete', [HubBookingController::class, 'complete'])
            ->middleware('can:hub-bookings.confirm')
            ->name('complete');
        Route::post('/mark-paid', [HubBookingController::class, 'markPaid'])
            ->middleware('can:hub-bookings.record-payment')
            ->name('mark-paid');
    });
});

// Graduate certificates
Route::prefix('certificates')->name('certificates.')->group(function (): void {
    Route::get('/', [CertificateController::class, 'index'])
        ->middleware('can:certificates.view-any')
        ->name('index');
    Route::post('/', [CertificateController::class, 'store'])
        ->middleware('can:certificates.issue')
        ->name('store');
    Route::get('/ready', [CertificateController::class, 'ready'])
        ->middleware('can:certificates.view-any')
        ->name('ready.index');
    Route::get('/rules', [CertificateController::class, 'rules'])
        ->middleware('can:certificates.view-any')
        ->name('rules.show');
    Route::put('/rules', [CertificateController::class, 'updateRules'])
        ->middleware('can:certificates.manage-rules')
        ->name('rules.update');
    Route::get('/assessments/{enrolment}', [CertificateController::class, 'assessment'])
        ->whereUuid('enrolment')
        ->middleware('can:certificates.view')
        ->name('assessments.show');
    Route::put('/assessments/{enrolment}', [CertificateController::class, 'assess'])
        ->whereUuid('enrolment')
        ->middleware('can:certificates.assess')
        ->name('assessments.update');

    Route::prefix('{certificate}')->whereUuid('certificate')->group(function (): void {
        Route::get('/', [CertificateController::class, 'show'])
            ->middleware('can:certificates.view')
            ->name('show');
        Route::get('/pdf', [CertificateController::class, 'pdf'])
            ->middleware('can:certificates.view')
            ->name('pdf');
        Route::post('/revoke', [CertificateController::class, 'revoke'])
            ->middleware('can:certificates.revoke')
            ->name('revoke');
        Route::post('/reissue', [CertificateController::class, 'reissue'])
            ->middleware(['can:certificates.issue', 'can:certificates.revoke'])
            ->name('reissue');
    });
});

// Aptitude test settings
Route::get('/scholarship-test', [AptitudeTestSettingsController::class, 'show'])
    ->middleware('can:scholarships.view')
    ->name('scholarship-test.show');
Route::put('/scholarship-test', [AptitudeTestSettingsController::class, 'update'])
    ->middleware('can:scholarships.update')
    ->name('scholarship-test.update');

// Aptitude test questions (staff see the correct answers)
Route::prefix('scholarship-test/questions')->name('scholarship-test.questions.')->group(function (): void {
    Route::get('/', [AptitudeQuestionController::class, 'show'])->middleware('can:scholarships.view')->name('show');
    Route::post('/', [AptitudeQuestionController::class, 'store'])->middleware('can:scholarships.update')->name('store');
    Route::put('/order', [AptitudeQuestionController::class, 'reorder'])->middleware('can:scholarships.update')->name('reorder');
    Route::put('/{aptitudeQuestion}', [AptitudeQuestionController::class, 'update'])->whereUuid('aptitudeQuestion')->middleware('can:scholarships.update')->name('update');
    Route::delete('/{aptitudeQuestion}', [AptitudeQuestionController::class, 'destroy'])->whereUuid('aptitudeQuestion')->middleware('can:scholarships.update')->name('destroy');
});

// Payments
Route::prefix('payments')->name('payments.')->group(function (): void {
    Route::get('/', [PaymentController::class, 'index'])
        ->middleware('can:payments.view-any')
        ->name('index');
    Route::post('/exports', [PaymentExportController::class, 'store'])
        ->middleware('can:payments.export')
        ->name('exports.store');
    Route::get('/exports/{export}', [PaymentExportController::class, 'show'])
        ->whereUuid('export')
        ->middleware('can:payments.export')
        ->name('exports.show');

    Route::prefix('{payment}')->whereUuid('payment')->group(function (): void {
        Route::get('/', [PaymentController::class, 'show'])
            ->middleware('can:payments.view')
            ->name('show');
        Route::post('/confirm-transfer', [PaymentController::class, 'confirmTransfer'])
            ->middleware('can:payments.confirm-transfer')
            ->name('confirm-transfer');
        Route::post('/confirm-cash', [PaymentController::class, 'confirmCash'])
            ->middleware('can:payments.record-cash')
            ->name('confirm-cash');
        Route::get('/receipt', [PaymentController::class, 'receipt'])
            ->middleware('can:payments.view-receipt')
            ->name('receipt');
    });
});

// Discount codes
Route::prefix('promo-codes')->name('promo-codes.')->group(function (): void {
    Route::get('/', [PromoCodeController::class, 'index'])
        ->middleware('can:promo-codes.view-any')
        ->name('index');
    Route::post('/', [PromoCodeController::class, 'store'])
        ->middleware('can:promo-codes.create')
        ->name('store');

    Route::prefix('{promoCode}')->whereUuid('promoCode')->group(function (): void {
        Route::get('/', [PromoCodeController::class, 'show'])
            ->middleware('can:promo-codes.view-any')
            ->name('show');
        Route::patch('/', [PromoCodeController::class, 'update'])
            ->middleware('can:promo-codes.update')
            ->name('update');
        Route::post('/toggle', [PromoCodeController::class, 'toggle'])
            ->middleware('can:promo-codes.update')
            ->name('toggle');
        Route::delete('/', [PromoCodeController::class, 'destroy'])
            ->middleware('can:promo-codes.delete')
            ->name('destroy');
    });
});

// Finance figures
Route::get('/finance/kpis', [FinanceController::class, 'kpis'])
    ->middleware('can:payments.view-any')
    ->name('finance.kpis');
Route::get('/finance/funding-summary', [FinanceController::class, 'fundingSummary'])
    ->middleware('can:payments.view-any')
    ->name('finance.funding-summary');

// Unified inbox. Permissions depend on each request's type (InboxRequestPolicy).
Route::prefix('requests')->name('requests.')->group(function (): void {
    Route::get('/', [InboxController::class, 'index'])
        ->middleware('can:viewAny,'.InboxRequest::class)
        ->name('index');

    Route::prefix('{inboxRequest}')->whereUuid('inboxRequest')->group(function (): void {
        Route::get('/', [InboxController::class, 'show'])
            ->middleware('can:view,inboxRequest')
            ->name('show');
        Route::get('/cv', [InboxController::class, 'cv'])
            ->middleware('can:view,inboxRequest')
            ->name('cv');
        Route::get('/owners', [InboxController::class, 'owners'])
            ->middleware('can:assign,inboxRequest')
            ->name('owners');
        Route::patch('/status', [InboxController::class, 'status'])
            ->middleware('can:update,inboxRequest')
            ->name('status');
        Route::put('/owner', [InboxController::class, 'owner'])
            ->middleware('can:assign,inboxRequest')
            ->name('owner');
        Route::post('/notes', [InboxController::class, 'note'])
            ->middleware('can:update,inboxRequest')
            ->name('notes.store');
        Route::post('/actions/{action}', [InboxController::class, 'action'])
            ->where('action', '[a-z-]+')
            ->middleware('can:act,inboxRequest,action')
            ->name('actions');
    });
});

// Website content (blog, stories, talent, careers, FAQs, videos)
Route::prefix('content')->name('content.')->group(function (): void {
    Route::prefix('blog-categories')->name('blog-categories.')->group(function (): void {
        Route::get('/', [BlogCategoryController::class, 'index'])
            ->middleware('can:blog.view-any')
            ->name('index');
        Route::post('/', [BlogCategoryController::class, 'store'])
            ->middleware('can:blog-categories.manage')
            ->name('store');
        Route::patch('/{blogCategory}', [BlogCategoryController::class, 'update'])
            ->whereUuid('blogCategory')
            ->middleware('can:blog-categories.manage')
            ->name('update');
        Route::delete('/{blogCategory}', [BlogCategoryController::class, 'destroy'])
            ->whereUuid('blogCategory')
            ->middleware('can:blog-categories.manage')
            ->name('destroy');
    });

    Route::prefix('video-categories')->name('video-categories.')->group(function (): void {
        Route::get('/', [VideoCategoryController::class, 'index'])
            ->middleware('can:videos.view-any')
            ->name('index');
        Route::post('/', [VideoCategoryController::class, 'store'])
            ->middleware('can:video-categories.manage')
            ->name('store');
        Route::patch('/{videoCategory}', [VideoCategoryController::class, 'update'])
            ->whereUuid('videoCategory')
            ->middleware('can:video-categories.manage')
            ->name('update');
        Route::delete('/{videoCategory}', [VideoCategoryController::class, 'destroy'])
            ->whereUuid('videoCategory')
            ->middleware('can:video-categories.manage')
            ->name('destroy');
    });

    Route::put('/talent/{talentProfile}/consent', TalentConsentController::class)
        ->whereUuid('talentProfile')
        ->middleware('can:talent.publish')
        ->name('talent.consent');

    foreach (ContentCollection::cases() as $collection) {
        $flag = $collection->featureFlag();

        Route::prefix($collection->value)->name("{$collection->value}.")->middleware($flag !== null ? ["feature:{$flag}"] : [])->group(function () use ($collection): void {
            $route = static fn (string $method, string $uri, string $action, string $ability) => Route::{$method}($uri, [ContentController::class, $action])
                ->defaults('collection', $collection->value)
                ->middleware('can:'.$collection->permission($ability))
                ->whereUuid($collection->parameter());
            $item = '/{'.$collection->parameter().'}';

            $route('get', '/', 'index', 'view-any')->name('index');
            $route('post', '/', 'store', 'create')->name('store');
            $route('get', $item, 'show', 'view')->name('show');
            $route('patch', $item, 'update', 'update')->name('update');
            $route('delete', $item, 'destroy', 'delete')->name('destroy');
            $route('post', "{$item}/publish", 'publish', 'publish')->name('publish');
            $route('post', "{$item}/unpublish", 'unpublish', 'publish')->name('unpublish');

            if ($collection->mediaKind() !== null) {
                $route('post', "{$item}/media", 'media', 'update')->middleware('throttle:admin-uploads')->name('media');
            }
        });
    }
});

// Dashboard (staff pass: each block checks the caller's own permissions) and reports
Route::get('/dashboard', [ReportController::class, 'dashboard'])
    ->middleware('can:admin.access')
    ->name('dashboard');
Route::get('/reports/{report}', [ReportController::class, 'show'])
    ->whereIn('report', array_column(ReportType::cases(), 'value'))
    ->middleware('can:reports.view')
    ->name('reports.show');

// Integrations and message templates
Route::get('/integrations', [IntegrationController::class, 'index'])
    ->middleware('can:settings.view')
    ->name('integrations');
Route::post('/integrations', [IntegrationController::class, 'store'])
    ->middleware('can:integrations.manage')
    ->name('integrations.store');
Route::patch('/integrations/{integrationKey}', [IntegrationController::class, 'update'])
    ->where('integrationKey', '[a-z0-9_]+')
    ->middleware('can:integrations.manage')
    ->name('integrations.update');
Route::delete('/integrations/{integrationKey}', [IntegrationController::class, 'destroy'])
    ->where('integrationKey', '[a-z0-9_]+')
    ->middleware('can:integrations.manage')
    ->name('integrations.destroy');
Route::get('/notification-channels', [TemplateController::class, 'channels'])
    ->middleware('can:settings.view')
    ->name('notification-channels.show');
Route::put('/notification-channels', [TemplateController::class, 'updateChannels'])
    ->middleware('can:settings.update')
    ->name('notification-channels.update');
Route::get('/notification-deliveries', [TemplateController::class, 'deliveries'])
    ->middleware('can:settings.view')
    ->name('notification-deliveries.index');
Route::prefix('notification-templates')->name('notification-templates.')->group(function (): void {
    Route::get('/', [TemplateController::class, 'index'])
        ->middleware('can:settings.view')
        ->name('index');
    Route::post('/', [TemplateController::class, 'store'])
        ->middleware('can:settings.update')
        ->name('store');

    Route::prefix('{notificationTemplate}')->whereUuid('notificationTemplate')->group(function (): void {
        Route::get('/', [TemplateController::class, 'show'])
            ->middleware('can:settings.view')
            ->name('show');
        Route::patch('/', [TemplateController::class, 'update'])
            ->middleware('can:settings.update')
            ->name('update');
        Route::delete('/', [TemplateController::class, 'destroy'])
            ->middleware('can:settings.update')
            ->name('destroy');
        Route::post('/send', [TemplateController::class, 'send'])
            ->middleware('can:settings.update')
            ->name('send');
        Route::post('/preview', [TemplateController::class, 'preview'])
            ->middleware('can:settings.view')
            ->name('preview');
    });
});

// Assignment submissions: review and grading
Route::prefix('assignments/submissions')->whereUuid('submission')->name('assignments.submissions.')->group(function (): void {
    Route::get('/', [SubmissionController::class, 'index'])
        ->middleware('can:assignments.view-any')
        ->name('index');
    Route::get('/{submission}', [SubmissionController::class, 'show'])
        ->middleware('can:assignments.view-any')
        ->name('show');
    Route::post('/{submission}/grade', [SubmissionController::class, 'grade'])
        ->middleware('can:assignments.grade')
        ->name('grade');
});
