<?php

declare(strict_types=1);

use App\Models\Application;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Notification;

test('demo data fills the dashboard and reports, only once', function (): void {
    Notification::fake();
    config(['tfn.initial_super_admin.email' => 'boss@example.com', 'tfn.initial_super_admin.password' => 'a-long-password-1']);
    $this->seed(DatabaseSeeder::class);

    $this->artisan('db:seed', ['--class' => DemoSeeder::class])->assertSuccessful();
    $applications = Application::query()->count();
    $this->artisan('db:seed', ['--class' => DemoSeeder::class])->assertSuccessful();

    expect(Application::query()->count())->toBe($applications);

    actingAsRole('super-admin');
    $dashboard = (array) $this->getJson('/api/v1/admin/dashboard')->assertOk()->json('data');

    foreach (['new_requests', 'seats_open', 'active_students', 'awaiting_allocation', 'revenue_collected_kobo', 'transfers_to_confirm'] as $kpi) {
        expect($dashboard['kpis'][$kpi])->toBeGreaterThan(0, $kpi);
    }

    foreach ($dashboard['needs_attention'] as $item) {
        if ($item['key'] === 'failed_jobs') {
            continue;
        }

        expect($item['count'])->toBeGreaterThan(0, $item['key']);
    }

    expect($this->getJson('/api/v1/admin/reports/cohort-health')->json('data.0.at_risk_count'))->toBeGreaterThan(0)
        ->and(User::query()->where('email', 'like', '%@'.DemoSeeder::DOMAIN)->count())->toBe(19);
});

test('demo data is refused in production', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class)
        ->and(Application::query()->count())->toBe(0);
});
