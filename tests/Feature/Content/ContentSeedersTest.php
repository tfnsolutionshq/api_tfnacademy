<?php

declare(strict_types=1);

use App\Enums\BlogPostStatus;
use App\Enums\CareerRoleStatus;
use App\Enums\CertificateStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CareerRole;
use App\Models\Certificate;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use Database\Seeders\BlogSeeder;
use Database\Seeders\CareerRoleSeeder;
use Database\Seeders\CertificateSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\TalentProfileSeeder;
use Database\Seeders\TestimonialSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(ProgrammeSeeder::class);
});

test('stage 5 seeders populate all spec json content with uuids and are idempotent', function (): void {
    $seeders = [
        TalentProfileSeeder::class,
        CertificateSeeder::class,
        BlogSeeder::class,
        CareerRoleSeeder::class,
        TestimonialSeeder::class,
    ];

    $this->seed($seeders);
    $this->seed($seeders);

    expect(TalentProfile::query()->count())->toBe(12)
        ->and(TalentProfile::query()->publiclyVisible()->count())->toBe(12)
        ->and(Certificate::query()->count())->toBe(3)
        ->and(BlogCategory::query()->count())->toBe(4)
        ->and(BlogPost::query()->count())->toBe(8)
        ->and(BlogPost::query()->where('status', BlogPostStatus::Published->value)->count())->toBe(8)
        ->and(CareerRole::query()->count())->toBe(7)
        ->and(CareerRole::query()->where('status', CareerRoleStatus::Open->value)->count())->toBe(7)
        ->and(Testimonial::query()->count())->toBe(8)
        ->and(Testimonial::query()->where('is_published', true)->count())->toBe(8);

    $talent = TalentProfile::query()->where('code', 't1')->firstOrFail();
    $cert = Certificate::query()->where('number', 'TFN-CERT-0001')->firstOrFail();
    $post = BlogPost::query()->where('slug', 'choose-your-first-tech-skill')->firstOrFail();
    $role = CareerRole::query()->where('code', 'r1')->firstOrFail();
    $testimonial = Testimonial::query()->where('student_name', 'Chiamaka Obi')->firstOrFail();

    expect(Str::isUuid($talent->id))->toBeTrue()
        ->and($talent->consent_given_at)->not->toBeNull()
        ->and($talent->is_published)->toBeTrue()
        ->and(Str::isUuid($cert->id))->toBeTrue()
        ->and($cert->status)->toBe(CertificateStatus::Valid)
        ->and(Str::isUuid($post->id))->toBeTrue()
        ->and($post->read_time)->toBe(5)
        ->and(Str::isUuid($role->id))->toBeTrue()
        ->and(Str::isUuid($testimonial->id))->toBeTrue();
});

test('blog post computes read_time automatically from body length when missing', function (): void {
    $category = BlogCategory::factory()->create();
    $longParagraph = implode(' ', array_fill(0, 420, 'laravel'));

    $post = BlogPost::query()->create([
        'slug' => 'computed-read-time-post',
        'title' => 'Computed Read Time Post',
        'excerpt' => 'Short summary for testing read time computation.',
        'category_id' => $category->id,
        'body' => [
            ['type' => 'paragraph', 'text' => $longParagraph],
            ['type' => 'list', 'items' => ['Item one', 'Item two']],
        ],
        'status' => BlogPostStatus::Published,
        'published_at' => now(),
        'author_name' => 'TFN Editorial',
        'read_time' => 0,
    ]);

    expect($post->read_time)->toBe(3)
        ->and($post->readTimeLabel())->toBe('3 min read');
});
