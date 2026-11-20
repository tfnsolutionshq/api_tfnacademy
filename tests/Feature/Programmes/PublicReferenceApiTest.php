<?php

declare(strict_types=1);

use App\Models\Faq;
use Database\Seeders\FaqSeeder;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\SettingSeeder;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        LookupOptionSeeder::class,
        FaqSeeder::class,
    ]);
});

test('faqs endpoint returns only published faqs in sort order', function (): void {
    Faq::factory()->unpublished()->create([
        'question' => 'Hidden internal draft question?',
        'sort_order' => 0,
    ]);

    $response = $this->getJson('/api/v1/faqs');

    $response->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonPath('data.0.question', 'Do I need any tech experience?');
});

test('public settings endpoint exposes public fields and excludes bank details and whatsapp community link', function (): void {
    $response = $this->getJson('/api/v1/settings/public');

    $response->assertOk()
        ->assertJsonPath('data.contact_email', 'info@tfnacademy.ng')
        ->assertJsonPath('data.contact_phone', '+2347120033922')
        ->assertJsonPath('data.whatsapp_support_number', '2347120033922')
        ->assertJsonPath('data.course_fee_kobo', 15_000_000)
        ->assertJsonPath('data.course_fee', 'NGN 150,000')
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonPath('data.payment_window_minutes', 30);

    expect($response->json('data'))
        ->toHaveKey('hub_address')
        ->not->toHaveKeys([
            'bank_name',
            'bank_account_name',
            'bank_account_number',
            'whatsapp_community_link',
        ]);
});

test('lookups endpoint returns all form option lists with remote training disabled', function (): void {
    $response = $this->getJson('/api/v1/lookups');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'states',
                'genders',
                'education_levels',
                'current_statuses',
                'heard_about_options',
                'starting_points',
                'training_environments',
                'contact_topics',
                'engagement_types',
                'kids_age_groups',
                'budget_ranges',
            ],
        ])
        ->assertJsonCount(16, 'data.states')
        ->assertJsonCount(3, 'data.genders')
        ->assertJsonCount(7, 'data.education_levels')
        ->assertJsonCount(5, 'data.current_statuses')
        ->assertJsonCount(9, 'data.heard_about_options')
        ->assertJsonCount(3, 'data.starting_points')
        ->assertJsonCount(9, 'data.contact_topics')
        ->assertJsonCount(4, 'data.engagement_types')
        ->assertJsonCount(2, 'data.kids_age_groups')
        ->assertJsonCount(6, 'data.budget_ranges');

    $environments = collect($response->json('data.training_environments'))->keyBy('code');

    expect($environments->get('inperson'))->toMatchArray([
        'code' => 'inperson',
        'enabled' => true,
    ])->and($environments->get('remote'))->toMatchArray([
        'code' => 'remote',
        'enabled' => false,
    ]);
});
