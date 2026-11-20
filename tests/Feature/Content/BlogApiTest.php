<?php

declare(strict_types=1);

use App\Enums\BlogPostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Carbon\CarbonImmutable;
use Database\Seeders\BlogSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function (): void {
    $this->seed(BlogSeeder::class);
});

test('blog categories endpoint returns categories in sort order with published counts', function (): void {
    $careerGuides = BlogCategory::query()->where('slug', 'career-guides')->firstOrFail();
    BlogPost::factory()->draft()->create(['category_id' => $careerGuides->id]);
    BlogPost::factory()->scheduled()->create(['category_id' => $careerGuides->id]);

    $response = $this->getJson('/api/v1/blog/categories');

    $response->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.slug', 'career-guides')
        ->assertJsonPath('data.0.posts_count', 4)
        ->assertJsonPath('data.1.slug', 'industry-insights')
        ->assertJsonPath('data.1.posts_count', 2);
});

test('blog list is paginated, hides draft/scheduled/future posts, and filters by category and search query', function (): void {
    $category = BlogCategory::query()->where('slug', 'study-tips')->firstOrFail();

    BlogPost::factory()->draft()->create([
        'slug' => 'hidden-draft-post',
        'title' => 'Hidden Draft DevOps Guide',
        'category_id' => $category->id,
    ]);

    BlogPost::factory()->scheduled(CarbonImmutable::now('UTC')->subMinute())->create([
        'slug' => 'hidden-scheduled-post',
        'title' => 'Hidden Scheduled DevOps Guide',
        'category_id' => $category->id,
    ]);

    BlogPost::factory()->create([
        'slug' => 'hidden-future-published-post',
        'title' => 'Hidden Future Published DevOps Guide',
        'category_id' => $category->id,
        'status' => BlogPostStatus::Published,
        'published_at' => CarbonImmutable::now('UTC')->addHour(),
    ]);

    $listResponse = $this->getJson('/api/v1/blog?per_page=5');
    $listResponse->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.total', 8);

    // Filter by category slug
    $this->getJson('/api/v1/blog?category=career-guides')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $this->getJson('/api/v1/blog?filter[category]=industry-insights')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Search across title
    $this->getJson('/api/v1/blog?q=DevOps')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'what-does-a-devops-engineer-do');

    // Search across excerpt
    $this->getJson('/api/v1/blog?q=analytics')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'digital-marketing-skills-businesses-need');

    // Search across category name
    $this->getJson('/api/v1/blog?q=Study Tips')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'learn-faster-studying-part-time');
});

test('blog detail returns full body and 3 related published posts and hides unpublished posts', function (): void {
    $response = $this->getJson('/api/v1/blog/choose-your-first-tech-skill');

    $response->assertOk()
        ->assertJsonPath('data.slug', 'choose-your-first-tech-skill')
        ->assertJsonPath('data.read_time', 5)
        ->assertJsonPath('data.read_time_label', '5 min read')
        ->assertJsonCount(3, 'data.related_posts')
        ->assertJsonStructure([
            'data' => [
                'id',
                'slug',
                'title',
                'excerpt',
                'category' => ['slug', 'name'],
                'body',
                'cover_url',
                'cover_icon',
                'author_name',
                'read_time',
                'read_time_label',
                'published_at',
                'related_posts',
            ],
        ]);

    $relatedSlugs = collect($response->json('data.related_posts'))->pluck('slug')->all();
    expect($relatedSlugs)->not->toContain('choose-your-first-tech-skill');

    $category = BlogCategory::query()->where('slug', 'career-guides')->firstOrFail();
    BlogPost::factory()->draft()->create([
        'slug' => 'draft-slug',
        'category_id' => $category->id,
    ]);

    $this->getJson('/api/v1/blog/draft-slug')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->getJson('/api/v1/blog/unknown-slug')
        ->assertStatus(404)
        ->assertJsonPath('code', 'NOT_FOUND');
});

test('scheduled blog post stays hidden until due and is published by blog:publish-scheduled command', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));

    $category = BlogCategory::query()->where('slug', 'career-guides')->firstOrFail();

    $duePost = BlogPost::factory()->scheduled(CarbonImmutable::parse('2026-11-20 10:30:00', 'UTC'))->create([
        'slug' => 'scheduled-due-post',
        'title' => 'Scheduled Post Ready to Go Live',
        'category_id' => $category->id,
    ]);

    $futurePost = BlogPost::factory()->scheduled(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'))->create([
        'slug' => 'scheduled-future-post',
        'title' => 'Scheduled Post Still In Future',
        'category_id' => $category->id,
    ]);

    $draftPost = BlogPost::factory()->draft()->create([
        'slug' => 'still-draft-post',
        'category_id' => $category->id,
    ]);

    // Before due time
    $this->artisan('blog:publish-scheduled')->assertSuccessful();
    $this->getJson('/api/v1/blog/scheduled-due-post')->assertStatus(404);

    // Move past due time, still hidden until command runs
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:35:00', 'UTC'));
    $this->getJson('/api/v1/blog/scheduled-due-post')->assertStatus(404);

    // Command publishes due post only
    $this->artisan('blog:publish-scheduled')
        ->expectsOutputToContain('Published 1 scheduled blog post(s).')
        ->assertSuccessful();

    expect($duePost->fresh()?->status)->toBe(BlogPostStatus::Published)
        ->and($futurePost->fresh()?->status)->toBe(BlogPostStatus::Scheduled)
        ->and($draftPost->fresh()?->status)->toBe(BlogPostStatus::Draft);

    $this->getJson('/api/v1/blog/scheduled-due-post')
        ->assertOk()
        ->assertJsonPath('data.slug', 'scheduled-due-post');

    $this->getJson('/api/v1/blog/scheduled-future-post')->assertStatus(404);

    // Verify scheduled task registration
    $scheduledCommands = collect(app(Schedule::class)->events())
        ->map(fn (Event $event): string => (string) $event->command)
        ->all();

    expect(collect($scheduledCommands)->contains(fn (string $cmd): bool => str_contains($cmd, 'blog:publish-scheduled')))->toBeTrue();
});
