<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SettingType;
use App\Models\Setting;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds platform settings from docs/specs/settings-and-promos.json (settings only).
 */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/settings-and-promos.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{settings: array<string, mixed>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $s = $spec['settings'];

        /** @var array<string, mixed> $bank */
        $bank = (array) ($s['bank'] ?? []);

        $definitions = [
            [
                'key' => 'course_fee_kobo',
                'value' => (string) $s['course_fee_kobo'],
                'type' => SettingType::Integer,
                'is_public' => true,
                'description' => 'Standard programme course fee in kobo.',
            ],
            [
                'key' => 'currency',
                'value' => (string) $s['currency'],
                'type' => SettingType::String,
                'is_public' => true,
                'description' => 'Default platform currency.',
            ],
            [
                'key' => 'payment_window_minutes',
                'value' => (string) $s['payment_window_minutes'],
                'type' => SettingType::Integer,
                'is_public' => true,
                'description' => 'Bank transfer payment hold window in minutes.',
            ],
            [
                'key' => 'scholarship_decision_working_days',
                'value' => (string) $s['scholarship_decision_working_days'],
                'type' => SettingType::Integer,
                'is_public' => true,
                'description' => 'Working days within which scholarship decisions are communicated.',
            ],
            [
                'key' => 'whatsapp_support_number',
                'value' => (string) $s['whatsapp_support_number'],
                'type' => SettingType::String,
                'is_public' => true,
                'description' => 'Public WhatsApp support number.',
            ],
            [
                'key' => 'contact_email',
                'value' => (string) $s['contact_email'],
                'type' => SettingType::String,
                'is_public' => true,
                'description' => 'Public admissions and general contact email.',
            ],
            [
                'key' => 'contact_phone',
                'value' => (string) $s['contact_phone'],
                'type' => SettingType::String,
                'is_public' => true,
                'description' => 'Public admissions and general contact phone.',
            ],
            [
                'key' => 'hub_address',
                'value' => (string) $s['hub_address'],
                'type' => SettingType::String,
                'is_public' => true,
                'description' => 'TFN Academy and TFN Hub physical address.',
            ],
            [
                'key' => 'whatsapp_community_link',
                'value' => (string) $s['whatsapp_community_link'],
                'type' => SettingType::String,
                'is_public' => false,
                'description' => 'Fallback WhatsApp community link shared only after confirmed payment.',
            ],
            [
                'key' => 'bank_name',
                'value' => (string) ($bank['bank_name'] ?? 'PLACEHOLDER'),
                'type' => SettingType::String,
                'is_public' => false,
                'description' => 'TFN bank name for bank transfer instructions.',
            ],
            [
                'key' => 'bank_account_name',
                'value' => (string) ($bank['account_name'] ?? 'PLACEHOLDER'),
                'type' => SettingType::String,
                'is_public' => false,
                'description' => 'TFN bank account name for bank transfer instructions.',
            ],
            [
                'key' => 'bank_account_number',
                'value' => (string) ($bank['account_number'] ?? 'PLACEHOLDER'),
                'type' => SettingType::String,
                'is_public' => false,
                'description' => 'TFN bank account number for bank transfer instructions.',
            ],
        ];

        foreach ($definitions as $definition) {
            Setting::query()->firstOrCreate(
                ['key' => $definition['key']],
                [
                    'value' => $definition['value'],
                    'type' => $definition['type'],
                    'is_public' => $definition['is_public'],
                    'description' => $definition['description'],
                ],
            );
        }
    }
}
