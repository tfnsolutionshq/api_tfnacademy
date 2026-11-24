<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SiteSlot;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds all frontend media slot keys with null media assets.
 */
class SiteSlotSeeder extends Seeder
{
    public function run(): void
    {
        $slots = [
            ['slot_key' => 'hero1', 'label' => 'Homepage hero primary image', 'section' => 'home'],
            ['slot_key' => 'hero2', 'label' => 'Homepage hero secondary image', 'section' => 'home'],
            ['slot_key' => 'hero3', 'label' => 'Homepage hero tertiary image', 'section' => 'home'],
            ['slot_key' => 'about', 'label' => 'About TFN Academy feature image', 'section' => 'about'],
            ['slot_key' => 'hub1', 'label' => 'TFN Hub showcase image 1', 'section' => 'hub'],
            ['slot_key' => 'hub2', 'label' => 'TFN Hub showcase image 2', 'section' => 'hub'],
            ['slot_key' => 'hub3', 'label' => 'TFN Hub showcase image 3', 'section' => 'hub'],
            ['slot_key' => 'corp1', 'label' => 'Corporate training banner image 1', 'section' => 'corporate'],
            ['slot_key' => 'corp2', 'label' => 'Corporate training banner image 2', 'section' => 'corporate'],
            ['slot_key' => 'kids1', 'label' => 'Kids & Teens banner image', 'section' => 'kids'],
            ['slot_key' => 'scholarships1', 'label' => 'Scholarships banner image', 'section' => 'scholarships'],
            ['slot_key' => 'talent1', 'label' => 'Hire talent banner image', 'section' => 'talent'],
            ['slot_key' => 'careers1', 'label' => 'Careers banner image', 'section' => 'careers'],
            ['slot_key' => 'blog1', 'label' => 'Blog banner image', 'section' => 'blog'],
        ];

        $path = base_path('docs/specs/programmes.json');
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{programmes: list<array{slug: string, name: string}>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['programmes'] as $programme) {
            $slots[] = [
                'slot_key' => 'prog-'.$programme['slug'],
                'label' => $programme['name'].' programme cover image',
                'section' => 'programmes',
            ];
        }

        foreach ($slots as $slot) {
            SiteSlot::query()->firstOrCreate(
                ['slot_key' => $slot['slot_key']],
                [
                    'label' => $slot['label'],
                    'section' => $slot['section'],
                    'media_asset_id' => null,
                    'alt_text' => null,
                ],
            );
        }
    }
}
