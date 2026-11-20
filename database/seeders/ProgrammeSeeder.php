<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CohortStatus;
use App\Enums\ProgrammeLevelKind;
use App\Models\Certification;
use App\Models\Cohort;
use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;
use App\Support\ProgrammeCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds programme categories, programmes, levels, modules, projects,
 * certifications, and initial open cohorts from docs/specs/programmes.json.
 */
class ProgrammeSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/programmes.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{
         *     categories: list<array{slug: string, name: string, icon: string, sort_order: int}>,
         *     programmes: list<array<string, mixed>>
         * } $spec
         */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $categoriesBySlug = [];

        foreach ($spec['categories'] as $catData) {
            $category = ProgrammeCategory::query()->firstOrCreate(
                ['slug' => $catData['slug']],
                [
                    'name' => $catData['name'],
                    'icon' => $catData['icon'],
                    'sort_order' => (int) $catData['sort_order'],
                ],
            );

            $categoriesBySlug[$category->slug] = $category;
        }

        foreach ($spec['programmes'] as $progData) {
            $categorySlug = (string) $progData['category'];
            $category = $categoriesBySlug[$categorySlug]
                ?? throw new RuntimeException("Unknown programme category slug: {$categorySlug}");

            /** @var array<string, string> $fiveQuestions */
            $fiveQuestions = $progData['five_questions'];

            $programme = Programme::query()->firstOrCreate(
                ['slug' => (string) $progData['slug']],
                [
                    'category_id' => $category->id,
                    'name' => (string) $progData['name'],
                    'short_name' => (string) $progData['short_name'],
                    'icon' => (string) $progData['icon'],
                    'tagline' => (string) $progData['tagline'],
                    'tags' => array_values(array_map('strval', (array) $progData['tags'])),
                    'tools_text' => (string) $progData['tools_text'],
                    'need_to_know' => $fiveQuestions['need_to_know'],
                    'able_to_do' => $fiveQuestions['able_to_do'],
                    'real_world_problem' => $fiveQuestions['real_world_problem'],
                    'proof_project' => $fiveQuestions['proof_project'],
                    'career_translation' => $fiveQuestions['career_translation'],
                    'sort_order' => (int) $progData['sort_order'],
                    'is_featured' => (bool) $progData['is_featured'],
                    'is_published' => true,
                    'published_at' => CarbonImmutable::now('UTC'),
                ],
            );

            $certPivot = [];
            foreach (array_values((array) $progData['certifications']) as $index => $certName) {
                $certification = Certification::query()->firstOrCreate([
                    'name' => (string) $certName,
                ]);
                $certPivot[$certification->id] = ['sort_order' => $index + 1];
            }

            if ($certPivot !== []) {
                $programme->certifications()->syncWithoutDetaching($certPivot);
            }

            foreach ((array) $progData['levels'] as $levelData) {
                /** @var array<string, mixed> $levelData */
                $kind = ProgrammeLevelKind::from((string) $levelData['kind']);

                $level = ProgrammeLevel::query()->firstOrCreate(
                    [
                        'programme_id' => $programme->id,
                        'kind' => $kind,
                    ],
                    [
                        'sort_order' => (int) $levelData['sort_order'],
                        'prerequisites' => (string) $levelData['prerequisites'],
                        'expectations' => (string) $levelData['expectations'],
                    ],
                );

                foreach ((array) $levelData['modules'] as $moduleData) {
                    /** @var array<string, mixed> $moduleData */
                    LevelModule::query()->firstOrCreate(
                        [
                            'programme_level_id' => $level->id,
                            'sort_order' => (int) $moduleData['sort_order'],
                        ],
                        [
                            'name' => (string) $moduleData['name'],
                            'description' => (string) $moduleData['description'],
                            'is_capstone' => (bool) $moduleData['is_capstone'],
                            'is_certification_prep' => (bool) $moduleData['is_certification_prep'],
                        ],
                    );
                }

                foreach ((array) $levelData['projects'] as $projectData) {
                    /** @var array<string, mixed> $projectData */
                    LevelProject::query()->firstOrCreate(
                        [
                            'programme_level_id' => $level->id,
                            'sort_order' => (int) $projectData['sort_order'],
                        ],
                        [
                            'label' => (string) $projectData['label'],
                            'description' => (string) $projectData['description'],
                            'is_capstone' => (bool) $projectData['is_capstone'],
                        ],
                    );
                }
            }

            if (! $programme->cohorts()->exists()) {
                Cohort::query()->create([
                    'programme_id' => $programme->id,
                    'name' => 'Current Cohort',
                    'start_date' => null,
                    'end_date' => null,
                    'seats_total' => (int) $progData['sample_seats_available'],
                    'seats_reserved' => 0,
                    'seats_taken' => 0,
                    'fee_kobo' => null,
                    'currency' => (string) config('tfn.currency', 'NGN'),
                    'whatsapp_link' => null,
                    'status' => CohortStatus::Open,
                ]);
            }
        }

        ProgrammeCache::flush();
    }
}
