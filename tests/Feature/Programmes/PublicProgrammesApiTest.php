<?php

declare(strict_types=1);

use App\Enums\CohortStatus;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\Setting;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        ProgrammeSeeder::class,
    ]);
});

test('programme categories endpoint returns all 5 categories in sort order', function (): void {
    $response = $this->getJson('/api/v1/programme-categories');

    $response->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('data.0.slug', 'software')
        ->assertJsonPath('data.0.programmes_count', 4)
        ->assertJsonPath('data.4.slug', 'business');
});

test('programmes list is paginated and returns list-card fields only', function (): void {
    $response = $this->getJson('/api/v1/programmes');

    $response->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.total', 19)
        ->assertJsonPath('meta.per_page', 15);

    $first = $response->json('data.0');

    expect($first)->toHaveKeys([
        'slug',
        'short_name',
        'tagline',
        'tags',
        'category',
        'icon',
        'level_kinds',
        'certification_count',
        'seats_available',
        'is_featured',
    ])->not->toHaveKeys([
        'tools_text',
        'five_questions',
        'levels',
        'deleted_at',
    ]);

    $this->getJson('/api/v1/programmes?page=2')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $this->getJson('/api/v1/programmes?per_page=101')
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');
});

test('programmes list filters by category and searches case-insensitively across fields, certifications, and modules', function (): void {
    $this->getJson('/api/v1/programmes?category=software')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $this->getJson('/api/v1/programmes?filter[category]=infra')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $reactSlugs = collect($this->getJson('/api/v1/programmes?q=react&per_page=50')->assertOk()->json('data'))
        ->pluck('slug')
        ->all();
    expect($reactSlugs)->toContain('frontend', 'fullstack', 'mobile');

    $awsSlugs = collect($this->getJson('/api/v1/programmes?q=AWS&per_page=50')->assertOk()->json('data'))
        ->pluck('slug')
        ->all();
    expect($awsSlugs)->toContain('cloud', 'backend', 'fullstack');

    $excelSlugs = collect($this->getJson('/api/v1/programmes?q=excel&per_page=50')->assertOk()->json('data'))
        ->pluck('slug')
        ->all();
    expect($excelSlugs)->toContain('data', 'business');

    // Module phrase search (lowercase against mixed-case module description/name)
    $moduleSlugs = collect($this->getJson('/api/v1/programmes?q=micro-frontend architecture&per_page=50')->assertOk()->json('data'))
        ->pluck('slug')
        ->all();
    expect($moduleSlugs)->toBe(['frontend']);
});

test('featured programmes endpoint returns only published featured programmes', function (): void {
    $response = $this->getJson('/api/v1/programmes/featured');

    $response->assertOk()
        ->assertJsonCount(10, 'data');

    $featuredFlags = collect($response->json('data'))->pluck('is_featured')->unique()->all();
    expect($featuredFlags)->toBe([true]);
});

test('unpublished programme is hidden from list, featured, show, and syllabus endpoints', function (): void {
    $fullstack = Programme::query()->where('slug', 'fullstack')->firstOrFail();
    $fullstack->update(['is_published' => false, 'published_at' => null]);

    $this->getJson('/api/v1/programmes?per_page=50')
        ->assertOk()
        ->assertJsonCount(18, 'data');

    $this->getJson('/api/v1/programmes/featured')
        ->assertOk()
        ->assertJsonCount(9, 'data');

    $this->getJson('/api/v1/programmes/fullstack')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->get('/api/v1/programmes/fullstack/syllabus')
        ->assertStatus(404);
});

test('unknown programme slug returns 404 envelope', function (): void {
    $this->getJson('/api/v1/programmes/does-not-exist')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});

test('programme detail returns full curriculum, seats_available, fee fallback, and omits whatsapp link', function (): void {
    $frontend = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $cohort = $frontend->openCohort()->firstOrFail();
    $cohort->update([
        'seats_reserved' => 2,
        'seats_taken' => 3,
        'whatsapp_link' => 'https://chat.whatsapp.com/secret-cohort-link',
    ]);

    $response = $this->getJson('/api/v1/programmes/frontend');

    $response->assertOk()
        ->assertJsonPath('data.slug', 'frontend')
        ->assertJsonPath('data.seats_available', 9)
        ->assertJsonPath('data.fee_kobo', 15_000_000)
        ->assertJsonPath('data.fee', 'NGN 150,000')
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonPath('data.cohort.seats_available', 9)
        ->assertJsonCount(2, 'data.levels')
        ->assertJsonCount(3, 'data.certifications')
        ->assertJsonStructure([
            'data' => [
                'id',
                'slug',
                'name',
                'short_name',
                'category',
                'tools_text',
                'five_questions' => [
                    'need_to_know',
                    'able_to_do',
                    'real_world_problem',
                    'proof_project',
                    'career_translation',
                ],
                'levels' => [
                    '*' => [
                        'kind',
                        'prerequisites',
                        'expectations',
                        'modules',
                        'projects',
                    ],
                ],
                'certifications',
                'seats_available',
                'fee_kobo',
                'fee',
            ],
        ]);

    expect($response->json('data.cohort'))->not->toHaveKey('whatsapp_link');

    // Cohort fee override takes precedence over global setting
    $cohort->update(['fee_kobo' => 22_500_000]);

    $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.fee_kobo', 22_500_000)
        ->assertJsonPath('data.fee', 'NGN 225,000');

    // No open cohort yields 0 seats_available and falls back to settings fee
    $cohort->update(['status' => CohortStatus::Closed]);

    $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.seats_available', 0)
        ->assertJsonPath('data.cohort', null)
        ->assertJsonPath('data.fee_kobo', 15_000_000)
        ->assertJsonPath('data.fee', 'NGN 150,000');
});

test('programme syllabus endpoint generates downloadable pdf', function (): void {
    $response = $this->get('/api/v1/programmes/frontend/syllabus');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="tfn-academy-frontend-syllabus.pdf"');

    expect(str_starts_with((string) $response->getContent(), '%PDF-'))->toBeTrue();
});

test('programme cache serves cached reads and invalidates via observer on model changes', function (): void {
    Cache::flush();

    $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.seats_available', 14);

    // Confirm second request hits cache (zero DB queries on programmes/cohorts)
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson('/api/v1/programmes/frontend')->assertOk();
    $queriesOnHit = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queriesOnHit)->toBeEmpty();

    if (Cache::getStore() instanceof TaggableStore) {
        expect(Cache::tags(['programmes'])->has('detail:frontend'))->toBeTrue();
    }

    // Mutate programme via Eloquent -> observer should flush cache
    $frontend = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $frontend->update(['tagline' => 'Updated cached tagline']);

    $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.tagline', 'Updated cached tagline');

    // Mutate cohort seats via Eloquent -> observer should flush cache
    $cohort = $frontend->openCohort()->firstOrFail();
    $cohort->update(['seats_taken' => 4]);

    $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.seats_available', 10);

    // Mutate setting course_fee_kobo -> observer should flush cache
    $feeSetting = Setting::query()->where('key', 'course_fee_kobo')->firstOrFail();
    $feeSetting->update(['value' => '18000000']);

    $this->getJson('/api/v1/programmes/frontend')
        ->assertOk()
        ->assertJsonPath('data.fee_kobo', 18_000_000)
        ->assertJsonPath('data.fee', 'NGN 180,000');
});
