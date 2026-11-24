<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MediaAsset>
 */
class MediaAssetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'disk' => (string) config('tfn.public_media_disk', 'public'),
            'path' => 'media/'.Str::uuid()->toString().'.jpg',
            'original_name' => 'sample.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 102_400,
            'width' => 1200,
            'height' => 800,
            'alt_text' => fake()->sentence(4),
            'collection' => 'site_slots',
            'uploaded_by' => null,
        ];
    }

    public function onPrivateDisk(): static
    {
        return $this->state(fn (): array => [
            'disk' => (string) config('filesystems.default', 'local'),
        ]);
    }
}
