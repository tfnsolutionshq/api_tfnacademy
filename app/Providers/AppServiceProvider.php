<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Certification;
use App\Models\Cohort;
use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\PersonalAccessToken;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;
use App\Models\Setting;
use App\Models\User;
use App\Observers\ProgrammeCacheObserver;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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
            return config('app.frontend_url')."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });

        $this->configureRateLimiting();
        $this->registerObservers();
    }

    private function registerObservers(): void
    {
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
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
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

        RateLimiter::for('promo-check', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('payment-init', function (Request $request): Limit {
            $key = strtolower(trim((string) ($request->input('email') ?? $request->route('application') ?? $request->ip())));

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('public-read', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        RateLimiter::for('admin-api', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by((string) ($user !== null ? $user->getKey() : $request->ip()));
        });
    }
}
