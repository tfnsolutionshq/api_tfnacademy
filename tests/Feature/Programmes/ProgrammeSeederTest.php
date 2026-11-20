<?php

declare(strict_types=1);

use App\Enums\CohortStatus;
use App\Enums\LookupGroup;
use App\Enums\ProgrammeLevelKind;
use App\Models\Certification;
use App\Models\Cohort;
use App\Models\Faq;
use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\LookupOption;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;
use App\Models\Setting;
use Database\Seeders\FaqSeeder;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Str;

test('stage 1 seeders populate exact counts from spec json files with uuids', function (): void {
    $this->seed([
        SettingSeeder::class,
        LookupOptionSeeder::class,
        FaqSeeder::class,
        ProgrammeSeeder::class,
    ]);

    expect(ProgrammeCategory::query()->count())->toBe(5)
        ->and(Programme::query()->count())->toBe(19)
        ->and(Programme::query()->published()->count())->toBe(19)
        ->and(Programme::query()->featured()->count())->toBe(10)
        ->and(ProgrammeLevel::query()->count())->toBe(32)
        ->and(ProgrammeLevel::query()->where('kind', ProgrammeLevelKind::Beginner->value)->count())->toBe(13)
        ->and(ProgrammeLevel::query()->where('kind', ProgrammeLevelKind::Advanced->value)->count())->toBe(13)
        ->and(ProgrammeLevel::query()->where('kind', ProgrammeLevelKind::SingleCourse->value)->count())->toBe(6)
        ->and(LevelModule::query()->count())->toBe(215)
        ->and(LevelProject::query()->count())->toBe(122)
        ->and(Certification::query()->count())->toBe(60)
        ->and(Cohort::query()->count())->toBe(19)
        ->and(Cohort::query()->where('status', CohortStatus::Open->value)->count())->toBe(19)
        ->and(Faq::query()->count())->toBe(8)
        ->and(Setting::query()->count())->toBe(12)
        ->and(Setting::query()->public()->count())->toBe(8)
        ->and(LookupOption::query()->where('group', LookupGroup::States->value)->count())->toBe(16)
        ->and(LookupOption::query()->where('group', LookupGroup::Genders->value)->count())->toBe(3)
        ->and(LookupOption::query()->where('group', LookupGroup::EducationLevels->value)->count())->toBe(7)
        ->and(LookupOption::query()->where('group', LookupGroup::CurrentStatuses->value)->count())->toBe(5)
        ->and(LookupOption::query()->where('group', LookupGroup::HeardAboutOptions->value)->count())->toBe(9)
        ->and(LookupOption::query()->where('group', LookupGroup::StartingPoints->value)->count())->toBe(3)
        ->and(LookupOption::query()->where('group', LookupGroup::TrainingEnvironments->value)->count())->toBe(2)
        ->and(LookupOption::query()->where('group', LookupGroup::ContactTopics->value)->count())->toBe(9)
        ->and(LookupOption::query()->where('group', LookupGroup::EngagementTypes->value)->count())->toBe(4)
        ->and(LookupOption::query()->where('group', LookupGroup::KidsAgeGroups->value)->count())->toBe(2)
        ->and(LookupOption::query()->where('group', LookupGroup::BudgetRanges->value)->count())->toBe(6);

    $frontend = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $frontendCohort = $frontend->openCohort()->firstOrFail();

    expect(Str::isUuid((string) $frontend->id))->toBeTrue()
        ->and(Str::isUuid((string) $frontendCohort->id))->toBeTrue()
        ->and($frontendCohort->seats_total)->toBe(14)
        ->and($frontendCohort->seats_available)->toBe(14);
});

test('stage 1 seeders are idempotent and do not overwrite existing edited content', function (): void {
    $seeders = [
        SettingSeeder::class,
        LookupOptionSeeder::class,
        FaqSeeder::class,
        ProgrammeSeeder::class,
    ];

    $this->seed($seeders);

    $frontend = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $frontend->update(['tagline' => 'Custom admin tagline']);

    $cohort = $frontend->openCohort()->firstOrFail();
    $cohort->update(['seats_total' => 30, 'seats_taken' => 5]);

    $faq = Faq::query()->orderBy('sort_order')->firstOrFail();
    $faq->update(['answer' => 'Edited FAQ answer']);

    $setting = Setting::query()->where('key', 'contact_email')->firstOrFail();
    $setting->update(['value' => 'admissions@tfnacademy.ng']);

    $this->seed($seeders);

    expect(Programme::query()->count())->toBe(19)
        ->and(LevelModule::query()->count())->toBe(215)
        ->and(Cohort::query()->count())->toBe(19)
        ->and(Faq::query()->count())->toBe(8)
        ->and(Setting::query()->count())->toBe(12)
        ->and($frontend->fresh()?->tagline)->toBe('Custom admin tagline')
        ->and($cohort->fresh()?->seats_total)->toBe(30)
        ->and($cohort->fresh()?->seats_available)->toBe(25)
        ->and($faq->fresh()?->answer)->toBe('Edited FAQ answer')
        ->and($setting->fresh()?->value)->toBe('admissions@tfnacademy.ng');
});
