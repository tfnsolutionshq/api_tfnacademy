<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Inbox\DescribeSubmission;
use App\Actions\Student\Points\AwardQuizPassPoints;
use App\Actions\Student\Schedule\SessionLinkWindow;
use App\Events\QuizPassed;
use App\Listeners\AlertOnFailedJob;
use App\Listeners\AlertOnFailedScheduledTask;
use App\Models\Application as ApplicationRecord;
use App\Models\AssignmentSubmission;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Certification;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\HubAmenity;
use App\Models\HubPrice;
use App\Models\HubSpace;
use App\Models\ItemCompletion;
use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\Payment;
use App\Models\PersonalAccessToken;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;
use App\Models\QuizAttempt;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\Video;
use App\Observers\EnrolmentSyncObserver;
use App\Observers\HomeCacheObserver;
use App\Observers\InboxSourceObserver;
use App\Observers\LearningActivityObserver;
use App\Observers\PaymentObserver;
use App\Observers\ProgrammeCacheObserver;
use App\Observers\PublicMediaObserver;
use App\Observers\StudentAccountObserver;
use App\Observers\StudentNoticeObserver;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaystackGateway;
use App\Services\WhatsApp\NullWhatsAppSender;
use App\Services\WhatsApp\WhatsAppSender;
use App\Support\FrontendUrl;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WhatsAppSender::class, NullWhatsAppSender::class);

        // One read of the meeting-link window per request, shared by every place that shows a session.
        $this->app->scoped(SessionLinkWindow::class);

        $this->app->bind(PaymentGateway::class, function (Application $app): PaymentGateway {
            $driver = strtolower(trim((string) config('tfn.payment_gateway', 'paystack')));

            return match ($driver) {
                'fake' => $app->make(FakeGateway::class),
                'paystack' => $app->make(PaystackGateway::class),
                default => throw new InvalidArgumentException("Unsupported payment gateway [{$driver}]."),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::preventLazyLoading(! app()->isProduction());

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        Gate::before(fn (User $user, string $ability): ?bool => $user->hasRole('super-admin') ? true : null);

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            /** @var User $notifiable */
            return FrontendUrl::resetPassword($token, $notifiable->getEmailForPasswordReset());
        });

        // Admin API: `{staff}` resolves only users holding a non-student role.
        Route::bind('staff', static fn (string $value): User => User::query()->staff()->findOrFail($value));
        Route::bind('student', static fn (string $value): User => User::query()->students()->findOrFail($value));
        Route::bind('instructor', static fn (string $value): User => User::query()->facilitators()->findOrFail($value));

        $this->configureRateLimiting();

        $this->configureQueueDefaults();

        Event::listen(JobFailed::class, AlertOnFailedJob::class);

        // Learner engagement: points and streak days follow learning actions (see LearningActivityObserver).
        ItemCompletion::observe(LearningActivityObserver::class);
        AssignmentSubmission::observe(LearningActivityObserver::class);
        QuizAttempt::observe(LearningActivityObserver::class);

        // In-app notices to a cohort's learners: staff announcements and session changes (see StudentNoticeObserver).
        ClassroomPost::observe(StudentNoticeObserver::class);
        ClassSession::observe(StudentNoticeObserver::class);
        Event::listen(QuizPassed::class, AwardQuizPassPoints::class);
        Event::listen(ScheduledTaskFailed::class, AlertOnFailedScheduledTask::class);
        $this->registerObservers();
    }

    /**
     * Jobs and notifications without their own rule are tried three times, 1 and then 5 minutes apart.
     */
    private function configureQueueDefaults(): void
    {
        Queue::createPayloadUsing(static fn (string $connection, ?string $queue, array $payload): array => [
            'maxTries' => $payload['maxTries'] ?? 3,
            'backoff' => $payload['backoff'] ?? '60,300',
        ]);
    }

    private function registerObservers(): void
    {
        SeatReservation::observe(EnrolmentSyncObserver::class);
        Payment::observe(PaymentObserver::class);
        ApplicationRecord::observe(StudentAccountObserver::class);

        foreach (DescribeSubmission::SOURCES as $source) {
            $source::observe(InboxSourceObserver::class);
        }

        $models = [
            ProgrammeCategory::class,
            Programme::class,
            ProgrammeLevel::class,
            LevelModule::class,
            LevelProject::class,
            Certification::class,
            Cohort::class,
            Setting::class,
        ];

        foreach ($models as $model) {
            $model::observe(ProgrammeCacheObserver::class);
        }

        foreach ([BlogPost::class, Testimonial::class, TalentProfile::class, Video::class] as $mediaModel) {
            $mediaModel::observe(PublicMediaObserver::class);
        }

        $homeModels = [
            BlogCategory::class,
            BlogPost::class,
            Testimonial::class,
            HubSpace::class,
            HubPrice::class,
            HubAmenity::class,
        ];

        foreach ($homeModels as $homeModel) {
            $homeModel::observe(HomeCacheObserver::class);
        }
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        // Applicant tracker: per IP, and per reference from one IP so a stranger cannot lock the owner out.
        RateLimiter::for('applicant-tracker', function (Request $request): array {
            $ip = (string) $request->ip();
            $reference = strtoupper(trim((string) $request->route('reference')));

            return [
                Limit::perMinute(30)->by("tracker-ip:{$ip}"),
                Limit::perHour(300)->by("tracker-ip-hour:{$ip}"),
                Limit::perMinute(20)->by("tracker-ref:{$reference}|{$ip}"),
            ];
        });

        // The applicant's aptitude test: autosave sends one request per answer, so the limits are looser than the tracker's,
        // but still per IP and per reference from one IP.
        RateLimiter::for('applicant-test', function (Request $request): array {
            $ip = (string) $request->ip();
            $reference = strtoupper(trim((string) $request->route('reference')));

            return [
                Limit::perMinute(90)->by("test-ip:{$ip}"),
                Limit::perHour(600)->by("test-ip-hour:{$ip}"),
                Limit::perMinute(60)->by("test-ref:{$reference}|{$ip}"),
            ];
        });

        RateLimiter::for('public-form', function (Request $request): array {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($ip),
                Limit::perHour(30)->by($ip),
            ];
        });

        RateLimiter::for('certificate-verify', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('application-lookup', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('promo-check', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('payment-init', function (Request $request): array {
            $key = strtolower(trim((string) ($request->input('email') ?? $request->route('reference') ?? $request->route('application') ?? $request->ip())));

            $ip = (string) $request->ip();

            // The per-IP limits stop one caller resetting the limit by changing the reference or email.
            return [
                Limit::perMinute(5)->by($key),
                Limit::perMinute(20)->by("ip-minute:{$ip}"),
                Limit::perHour(100)->by("ip-hour:{$ip}"),
            ];
        });

        // Staff uploads: only requests that actually carry a file count.
        RateLimiter::for('admin-uploads', function (Request $request): array {
            if ($request->allFiles() === []) {
                return [Limit::none()];
            }

            $key = (string) ($request->user()?->getKey() ?? $request->ip());

            return [
                Limit::perMinute(20)->by("minute:{$key}"),
                Limit::perDay(200)->by("day:{$key}"),
            ];
        });

        RateLimiter::for('public-read', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        RateLimiter::for('student-api', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by('student:'.($user !== null ? $user->getKey() : $request->ip()));
        });

        // Money and code actions a learner starts (pay, apply or remove a code, renew a hold, report a transfer): per
        // learner, on top of the general student limit. Refused requests count, so guessing codes is slowed too.
        RateLimiter::for('student-payments', function (Request $request): array {
            $key = (string) ($request->user()?->getKey() ?? $request->ip());

            return [
                Limit::perMinute(10)->by("student-payments:minute:{$key}"),
                Limit::perHour(60)->by("student-payments:hour:{$key}"),
            ];
        });

        // Signed student downloads carry no token, so key on the user the link was issued to as well as the address.
        RateLimiter::for('student-download', function (Request $request): array {
            return [
                Limit::perMinute(60)->by('student-download:ip:'.$request->ip()),
                Limit::perMinute(30)->by('student-download:user:'.(string) $request->query('u')),
            ];
        });

        // The calendar feed has no login: limit by address and by (a hash of) the secret, so one URL cannot be hammered.
        RateLimiter::for('student-feed', function (Request $request): array {
            return [
                Limit::perMinute(60)->by('student-feed:ip:'.$request->ip()),
                Limit::perMinute(20)->by('student-feed:token:'.hash('sha256', (string) $request->route('token'))),
            ];
        });

        // Posting and replying in a classroom: per learner, so one account cannot flood a cohort.
        RateLimiter::for('student-classroom-post', function (Request $request): array {
            $key = (string) ($request->user()?->getKey() ?? $request->ip());

            return [
                Limit::perMinute(6)->by("student-classroom:minute:{$key}"),
                Limit::perDay(60)->by("student-classroom:day:{$key}"),
            ];
        });

        // Student file uploads (classroom attachments). Only requests that carry a file count.
        RateLimiter::for('student-uploads', function (Request $request): array {
            if ($request->allFiles() === []) {
                return [Limit::none()];
            }

            $key = (string) ($request->user()?->getKey() ?? $request->ip());

            return [
                Limit::perHour(10)->by("student-uploads:hour:{$key}"),
                Limit::perDay(30)->by("student-uploads:day:{$key}"),
            ];
        });

        RateLimiter::for('admin-api', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by((string) ($user !== null ? $user->getKey() : $request->ip()));
        });
    }
}
