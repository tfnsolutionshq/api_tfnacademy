<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Applications\ApplicationController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Blog\BlogController;
use App\Http\Controllers\Api\V1\Careers\CareerApplicationController;
use App\Http\Controllers\Api\V1\Careers\CareerRoleController;
use App\Http\Controllers\Api\V1\Certificates\CertificateController;
use App\Http\Controllers\Api\V1\Certificates\PublicCertificateController;
use App\Http\Controllers\Api\V1\Consultations\ConsultationController;
use App\Http\Controllers\Api\V1\Contact\ContactMessageController;
use App\Http\Controllers\Api\V1\Corporate\CorporateController;
use App\Http\Controllers\Api\V1\Faqs\FaqController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Home\HomeController;
use App\Http\Controllers\Api\V1\Hub\HubController;
use App\Http\Controllers\Api\V1\Kids\KidsController;
use App\Http\Controllers\Api\V1\Lookups\LookupsController;
use App\Http\Controllers\Api\V1\Me\NotificationController as MyNotificationController;
use App\Http\Controllers\Api\V1\Media\SiteSlotController;
use App\Http\Controllers\Api\V1\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Payments\PaymentVerificationController;
use App\Http\Controllers\Api\V1\Payments\PaystackWebhookController;
use App\Http\Controllers\Api\V1\Payments\PromoCodeController;
use App\Http\Controllers\Api\V1\Programmes\CertificationController;
use App\Http\Controllers\Api\V1\Programmes\ProgrammeCategoryController;
use App\Http\Controllers\Api\V1\Programmes\ProgrammeController;
use App\Http\Controllers\Api\V1\Scholarships\ScholarshipController;
use App\Http\Controllers\Api\V1\Settings\PublicSettingsController;
use App\Http\Controllers\Api\V1\Talent\MyTalentConsentController;
use App\Http\Controllers\Api\V1\Talent\TalentController;
use App\Http\Controllers\Api\V1\Testimonials\TestimonialController;
use App\Http\Controllers\Api\V1\Videos\VideoCategoryController;
use App\Http\Controllers\Api\V1\Videos\VideoController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)
    ->middleware('throttle:public-read')
    ->name('api.v1.health');

Route::middleware('throttle:public-read')->group(function (): void {
    Route::get('/programme-categories', [ProgrammeCategoryController::class, 'index'])
        ->name('api.v1.programme-categories.index');

    Route::get('/programmes', [ProgrammeController::class, 'index'])
        ->name('api.v1.programmes.index');

    Route::get('/programmes/featured', [ProgrammeController::class, 'featured'])
        ->name('api.v1.programmes.featured');

    Route::get('/programmes/{slug}', [ProgrammeController::class, 'show'])
        ->name('api.v1.programmes.show');

    Route::get('/programmes/{slug}/syllabus', [ProgrammeController::class, 'syllabus'])
        ->name('api.v1.programmes.syllabus');

    Route::get('/certifications', [CertificationController::class, 'index'])
        ->name('api.v1.certifications.index');

    Route::get('/faqs', [FaqController::class, 'index'])
        ->name('api.v1.faqs.index');

    Route::get('/settings/public', PublicSettingsController::class)
        ->name('api.v1.settings.public');

    Route::get('/lookups', LookupsController::class)
        ->name('api.v1.lookups');

    Route::get('/scholarships', [ScholarshipController::class, 'index'])
        ->name('api.v1.scholarships.index');

    Route::get('/scholarships/{code}', [ScholarshipController::class, 'show'])
        ->name('api.v1.scholarships.show');

    Route::get('/kids', [KidsController::class, 'index'])
        ->middleware('feature:kids')
        ->name('api.v1.kids.index');

    Route::get('/corporate', [CorporateController::class, 'index'])
        ->middleware('feature:corporate')
        ->name('api.v1.corporate.index');

    Route::get('/talent', [TalentController::class, 'index'])
        ->middleware('feature:talent')
        ->name('api.v1.talent.index');

    Route::get('/talent/{code}', [TalentController::class, 'show'])
        ->middleware('feature:talent')
        ->name('api.v1.talent.show');

    Route::get('/blog', [BlogController::class, 'index'])
        ->name('api.v1.blog.index');

    Route::get('/blog/categories', [BlogController::class, 'categories'])
        ->name('api.v1.blog.categories');

    Route::get('/blog/{slug}', [BlogController::class, 'show'])
        ->name('api.v1.blog.show');

    Route::get('/careers/roles', [CareerRoleController::class, 'index'])
        ->middleware('feature:careers')
        ->name('api.v1.careers.roles.index');

    Route::get('/careers/roles/{code}', [CareerRoleController::class, 'show'])
        ->middleware('feature:careers')
        ->name('api.v1.careers.roles.show');

    Route::get('/video-categories', [VideoCategoryController::class, 'index'])
        ->name('api.v1.video-categories.index');

    Route::get('/videos', [VideoController::class, 'index'])
        ->name('api.v1.videos.index');

    Route::get('/videos/{video}', [VideoController::class, 'show'])
        ->whereUuid('video')
        ->name('api.v1.videos.show');

    Route::get('/testimonials', [TestimonialController::class, 'index'])
        ->name('api.v1.testimonials.index');

    Route::get('/hub', [HubController::class, 'index'])
        ->middleware('feature:hub')
        ->name('api.v1.hub.index');

    Route::get('/hub/spaces', [HubController::class, 'spaces'])
        ->middleware('feature:hub')
        ->name('api.v1.hub.spaces.index');

    Route::get('/hub/spaces/{slug}', [HubController::class, 'showSpace'])
        ->middleware('feature:hub')
        ->name('api.v1.hub.spaces.show');

    Route::post('/hub/quote', [HubController::class, 'quote'])
        ->middleware('feature:hub')
        ->name('api.v1.hub.quote');

    Route::get('/site/slots', SiteSlotController::class)
        ->name('api.v1.site.slots');

    Route::get('/home', HomeController::class)
        ->name('api.v1.home');

    Route::post('/programmes/recommend', [ProgrammeController::class, 'recommend'])
        ->name('api.v1.programmes.recommend');
});

Route::post('/hub/bookings', [HubController::class, 'storeBooking'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->middleware('feature:hub')
    ->name('api.v1.hub.bookings.store');

Route::get('/certificates/verify/{number}', [CertificateController::class, 'verify'])
    ->middleware('throttle:certificate-verify')
    ->name('api.v1.certificates.verify');

Route::get('/public/certificates/{number}', [PublicCertificateController::class, 'show'])
    ->middleware('throttle:certificate-verify')
    ->name('api.v1.public.certificates.show');

Route::post('/kids/registrations', [KidsController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->middleware('feature:kids')
    ->name('api.v1.kids.registrations.store');

Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->name('api.v1.contact.store');

Route::post('/corporate/requests', [CorporateController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->middleware('feature:corporate')
    ->name('api.v1.corporate.requests.store');

Route::post('/consultations', [ConsultationController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->middleware('feature:talent')
    ->name('api.v1.consultations.store');

Route::post('/careers/applications', [CareerApplicationController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->middleware('feature:careers')
    ->name('api.v1.careers.applications.store');

Route::post('/applications', [ApplicationController::class, 'store'])
    ->middleware(['throttle:public-form', 'honeypot'])
    ->name('api.v1.applications.store');

Route::get('/applications/{reference}', [ApplicationController::class, 'show'])
    ->middleware('throttle:application-lookup')
    ->name('api.v1.applications.show');

Route::post('/promo-codes/validate', [PromoCodeController::class, 'validateCode'])
    ->middleware('throttle:promo-check')
    ->name('api.v1.promo-codes.validate');

Route::post('/applications/{reference}/payments', [PaymentController::class, 'store'])
    ->middleware('throttle:payment-init')
    ->name('api.v1.applications.payments.store');

Route::get('/payments/{reference}', [PaymentController::class, 'show'])
    ->middleware('throttle:application-lookup')
    ->name('api.v1.payments.show');

Route::post('/payments/{reference}/transfer-made', [PaymentController::class, 'transferMade'])
    ->middleware('throttle:payment-init')
    ->name('api.v1.payments.transfer-made');

Route::post('/payments/{reference}/verify', PaymentVerificationController::class)
    ->middleware('throttle:application-lookup')
    ->name('api.v1.payments.verify');

Route::post('/payments/{reference}/renew', [PaymentController::class, 'renew'])
    ->middleware('throttle:payment-init')
    ->name('api.v1.payments.renew');

Route::get('/payments/{reference}/receipt', [PaymentController::class, 'receipt'])
    ->middleware('throttle:application-lookup')
    ->name('api.v1.payments.receipt');

Route::get('/payments/{reference}/receipt/download', [PaymentController::class, 'downloadReceipt'])
    ->middleware(['signed', 'throttle:public-read'])
    ->name('api.v1.payments.receipt.download');

Route::post('/webhooks/paystack', PaystackWebhookController::class)
    ->name('api.v1.webhooks.paystack');

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.login');

    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.forgot-password');

    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.reset-password');

    Route::middleware(['auth:sanctum', 'active', 'throttle:admin-api'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('api.v1.auth.logout-all');
        Route::post('/change-password', [AuthController::class, 'changePassword'])->name('api.v1.auth.change-password');
    });
});

// The signed-in user's own talent consent and notifications (ownership-scoped).
Route::middleware(['auth:sanctum', 'active', 'password.changed', 'throttle:admin-api'])->group(function (): void {
    Route::get('/me/talent-consent', [MyTalentConsentController::class, 'show'])
        ->name('api.v1.me.talent-consent.show');
    Route::put('/me/talent-consent', [MyTalentConsentController::class, 'update'])
        ->name('api.v1.me.talent-consent.update');

    Route::get('/me/notifications', [MyNotificationController::class, 'index'])
        ->name('api.v1.me.notifications.index');
    Route::post('/me/notifications/read-all', [MyNotificationController::class, 'readAll'])
        ->name('api.v1.me.notifications.read-all');
    Route::post('/me/notifications/{notification}/read', [MyNotificationController::class, 'read'])
        ->whereUuid('notification')
        ->name('api.v1.me.notifications.read');
});
