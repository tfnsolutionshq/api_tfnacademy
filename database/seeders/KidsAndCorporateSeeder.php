<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CorporateContentSection;
use App\Models\CorporateContent;
use App\Models\CorporateTrainingArea;
use App\Models\KidsProgramme;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Idempotently seeds Kids & Teens programmes and Corporate Training content
 * from docs/specs/kids-and-corporate.json.
 */
class KidsAndCorporateSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/kids-and-corporate.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /**
         * @var array{
         *   kids: array{
         *     programmes: list<array{name: string, description: string, icon: string, tags: list<string>, sort_order: int}>
         *   },
         *   corporate: array{
         *     training_areas: list<array{name: string, description: string, icon: string, sort_order: int}>,
         *     formats: list<array{name: string, description: string}>,
         *     customisation: list<array{name: string, description: string}>,
         *     who_we_train: list<string>,
         *     process_steps: list<array{step: int, title: string, description: string}>
         *   }
         * } $spec
         */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['kids']['programmes'] as $programme) {
            $slug = Str::slug($programme['name']);

            KidsProgramme::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $programme['name'],
                    'description' => $programme['description'],
                    'icon' => $programme['icon'],
                    'tags' => $programme['tags'],
                    'sort_order' => $programme['sort_order'],
                    'is_active' => true,
                ],
            );
        }

        $corporate = $spec['corporate'];

        foreach ($corporate['training_areas'] as $area) {
            $slug = Str::slug($area['name']);

            CorporateTrainingArea::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $area['name'],
                    'description' => $area['description'],
                    'icon' => $area['icon'],
                    'sort_order' => $area['sort_order'],
                    'is_active' => true,
                ],
            );
        }

        foreach ($corporate['formats'] as $index => $item) {
            CorporateContent::query()->firstOrCreate(
                [
                    'section' => CorporateContentSection::Formats->value,
                    'key' => Str::slug($item['name']),
                ],
                [
                    'title' => $item['name'],
                    'description' => $item['description'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'metadata' => null,
                ],
            );
        }

        foreach ($corporate['customisation'] as $index => $item) {
            CorporateContent::query()->firstOrCreate(
                [
                    'section' => CorporateContentSection::Customisation->value,
                    'key' => Str::slug($item['name']),
                ],
                [
                    'title' => $item['name'],
                    'description' => $item['description'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'metadata' => null,
                ],
            );
        }

        foreach ($corporate['who_we_train'] as $index => $title) {
            CorporateContent::query()->firstOrCreate(
                [
                    'section' => CorporateContentSection::WhoWeTrain->value,
                    'key' => Str::slug($title),
                ],
                [
                    'title' => $title,
                    'description' => null,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'metadata' => null,
                ],
            );
        }

        foreach ($corporate['process_steps'] as $step) {
            CorporateContent::query()->firstOrCreate(
                [
                    'section' => CorporateContentSection::ProcessSteps->value,
                    'key' => 'step-'.$step['step'],
                ],
                [
                    'title' => $step['title'],
                    'description' => $step['description'],
                    'sort_order' => $step['step'],
                    'is_active' => true,
                    'metadata' => ['step' => $step['step']],
                ],
            );
        }
    }
}
