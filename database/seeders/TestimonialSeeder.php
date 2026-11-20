<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Programme;
use App\Models\Testimonial;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds sample student testimonials from docs/specs/testimonials.json (OD-05).
 */
class TestimonialSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/testimonials.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{items: list<array<string, mixed>>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        // Sample testimonials (OD-05) — replace with real consented student stories before launch.
        foreach ($spec['items'] as $item) {
            $programmeSlug = isset($item['programme_slug']) && is_string($item['programme_slug'])
                ? trim($item['programme_slug'])
                : '';

            $programme = $programmeSlug !== ''
                ? Programme::query()->where('slug', $programmeSlug)->first()
                : null;

            Testimonial::query()->firstOrCreate(
                [
                    'student_name' => (string) $item['student_name'],
                    'programme_label' => (string) $item['programme_label'],
                ],
                [
                    'programme_id' => $programme?->id,
                    'quote' => (string) $item['quote'],
                    'is_published' => true,
                    'sort_order' => (int) $item['sort_order'],
                ],
            );
        }
    }
}
