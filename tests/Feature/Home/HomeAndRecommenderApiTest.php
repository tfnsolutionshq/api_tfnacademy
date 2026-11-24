<?php

declare(strict_types=1);

use App\Models\BlogPost;
use App\Models\Programme;
use Database\Seeders\BlogSeeder;
use Database\Seeders\HubSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\TestimonialSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        ProgrammeSeeder::class,
        BlogSeeder::class,
        TestimonialSeeder::class,
        HubSeeder::class,
    ]);
});

test('home aggregate endpoint returns featured programmes, 3 latest blog posts, testimonials, hub teaser, stats, and caches reads', function (): void {
    DB::enableQueryLog();
    DB::flushQueryLog();

    $first = $this->getJson('/api/v1/home');
    $coldQueries = count(DB::getQueryLog());

    $first->assertOk()
        ->assertJsonCount(10, 'data.featured_programmes')
        ->assertJsonCount(3, 'data.latest_blog_posts')
        ->assertJsonCount(8, 'data.testimonials')
        ->assertJsonPath('data.hub_teaser.closing_time', '18:00')
        ->assertJsonCount(3, 'data.hub_teaser.spaces')
        ->assertJsonCount(8, 'data.hub_teaser.amenities')
        ->assertJsonPath('data.stats.programmes_count', 19)
        ->assertJsonPath('data.stats.certifications_count', 60);

    expect($coldQueries)->toBeGreaterThan(0);

    // Warm cache hit executes zero DB queries
    DB::flushQueryLog();
    $second = $this->getJson('/api/v1/home');
    $warmQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $second->assertOk()
        ->assertJsonPath('data.stats.programmes_count', 19);
    expect($warmQueries)->toBe(0);

    // Observer flushes home cache when a contributing model changes
    $post = BlogPost::query()
        ->published()
        ->orderByDesc('published_at')
        ->orderByDesc('created_at')
        ->firstOrFail();
    $post->update(['title' => 'Updated Featured Blog Title']);

    $third = $this->getJson('/api/v1/home');
    $third->assertOk();
    expect(collect($third->json('data.latest_blog_posts'))->pluck('title')->all())
        ->toContain('Updated Featured Blog Title');
});

test('programme recommender returns top 3 ranked programmes for interest and technical level', function (
    string $interest,
    int $technicalLevel,
    array $expectedSlugs,
): void {
    $response = $this->postJson('/api/v1/programmes/recommend', [
        'interest' => $interest,
        'technical_level' => $technicalLevel,
    ]);

    $response->assertOk()
        ->assertJsonCount(3, 'data');

    expect(collect($response->json('data'))->pluck('slug')->all())->toBe($expectedSlugs)
        ->and($response->json('data.0.rank'))->toBe(1)
        ->and($response->json('data.0.score'))->toBeGreaterThanOrEqual($response->json('data.1.score'))
        ->and($response->json('data.1.score'))->toBeGreaterThanOrEqual($response->json('data.2.score'));
})->with([
    'software + very technical' => ['software', 2, ['fullstack', 'frontend', 'backend']],
    'infra + very technical' => ['infra', 2, ['cloud', 'cyber', 'network']],
    'creative + creative/people' => ['creative', 0, ['graphics', 'video', 'branding']],
    'business + mixed' => ['business', 1, ['product', 'project', 'business']],
    'data + mixed' => ['data', 1, ['data', 'ai', 'product']],
]);

test('programme recommender excludes unpublished programmes and validates input', function (): void {
    Programme::query()->where('slug', 'fullstack')->update(['is_published' => false]);

    $response = $this->postJson('/api/v1/programmes/recommend', [
        'interest' => 'software',
        'technical_level' => 2,
    ]);

    $response->assertOk()->assertJsonCount(3, 'data');
    expect(collect($response->json('data'))->pluck('slug')->all())
        ->not->toContain('fullstack');

    $this->postJson('/api/v1/programmes/recommend', [
        'interest' => 'invalid-interest',
        'technical_level' => 5,
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => ['interest', 'technical_level']]);
});
