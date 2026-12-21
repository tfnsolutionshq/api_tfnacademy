<?php

declare(strict_types=1);

namespace App\Support\Settings;

use App\Enums\PointSource;
use App\Enums\SettingType;
use App\Support\Integrations;
use Illuminate\Validation\Rule;

/**
 * Whitelist of admin-editable settings (admin spec section 12): academy profile, branding and feature flags.
 * Keys are `{group}.{name}`. Existing settings (course fee, bank details, ...) are not managed here.
 */
final class SettingsRegistry
{
    public const GROUPS = ['profile', 'branding', 'features', 'scholarships', 'certificates', 'hub', 'integrations', 'support', 'schedule', 'points'];

    /**
     * @return array<string, array{group: string, type: SettingType, rules: list<mixed>, default: mixed, description: string}>
     */
    public static function definitions(): array
    {
        $color = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        $definitions = [
            'profile.name' => ['type' => SettingType::String, 'rules' => ['required', 'string', 'max:120'], 'default' => 'TFN Academy', 'description' => 'Academy name'],
            'profile.domain' => ['type' => SettingType::String, 'rules' => ['nullable', 'string', 'max:191', 'regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i'], 'default' => null, 'description' => 'Academy domain'],
            'profile.currency' => ['type' => SettingType::String, 'rules' => ['required', 'string', 'regex:/^[A-Z]{3}$/'], 'default' => 'NGN', 'description' => 'Display currency'],
            'profile.timezone' => ['type' => SettingType::String, 'rules' => ['required', 'string', 'timezone:all'], 'default' => 'Africa/Lagos', 'description' => 'Display timezone'],
            'branding.logo_media_id' => ['type' => SettingType::String, 'rules' => ['nullable', 'uuid', Rule::exists('media_assets', 'id')->whereNull('deleted_at')->where('mime_type', ['image/jpeg', 'image/png', 'image/webp'])], 'default' => null, 'description' => 'Logo (media asset id)'],
            'branding.primary_color' => ['type' => SettingType::String, 'rules' => $color, 'default' => null, 'description' => 'Primary brand colour'],
            'branding.secondary_color' => ['type' => SettingType::String, 'rules' => $color, 'default' => null, 'description' => 'Secondary brand colour'],
        ];

        foreach (['hub', 'corporate', 'kids', 'talent', 'careers'] as $flag) {
            $definitions["features.{$flag}"] = [
                'type' => SettingType::Boolean,
                'rules' => ['required', 'boolean'],
                'default' => true,
                'description' => ucfirst($flag).' feature enabled',
            ];
        }

        $definitions['scholarships.test_pass_mark'] = [
            'type' => SettingType::Integer,
            'rules' => ['required', 'integer', 'min:1', 'max:100'],
            'default' => 70,
            'description' => 'Aptitude test pass mark (percentage)',
        ];
        $definitions['scholarships.test_minutes'] = [
            'type' => SettingType::Integer,
            'rules' => ['required', 'integer', 'min:5', 'max:180'],
            'default' => 45,
            'description' => 'Aptitude test duration in minutes',
        ];
        $definitions['scholarships.test_attempts'] = [
            'type' => SettingType::Integer,
            'rules' => ['required', 'integer', 'min:1', 'max:5'],
            'default' => 1,
            'description' => 'Attempts an applicant gets at the aptitude test',
        ];

        foreach (['min_completion' => 90, 'min_attendance' => 80, 'min_grade' => 60] as $rule => $default) {
            $definitions["certificates.{$rule}"] = [
                'type' => SettingType::Integer,
                'rules' => ['required', 'integer', 'min:0', 'max:100'],
                'default' => $default,
                'description' => 'Certificate rule: '.str_replace('_', ' ', $rule).' (percentage)',
            ];
        }

        $definitions['certificates.require_capstone'] = [
            'type' => SettingType::Boolean,
            'rules' => ['required', 'boolean'],
            'default' => true,
            'description' => 'Certificate rule: capstone must be approved',
        ];

        foreach (['opening_time' => '08:00', 'closing_time' => '18:00'] as $name => $default) {
            $definitions["hub.{$name}"] = [
                'type' => SettingType::String,
                'rules' => ['required', 'date_format:H:i'],
                'default' => $default,
                'description' => 'TFN Hub '.str_replace('_', ' ', $name),
            ];
        }

        // Shown to students who are waiting for payment or allocation. Empty = nothing shown for that channel.
        $definitions['support.email'] = [
            'type' => SettingType::String,
            'rules' => ['nullable', 'email', 'max:191'],
            'default' => (string) config('tfn.mailboxes.contact') ?: null,
            'description' => 'Student support email',
        ];
        $definitions['support.phone'] = [
            'type' => SettingType::String,
            'rules' => ['nullable', 'string', 'max:30'],
            'default' => null,
            'description' => 'Student support phone number',
        ];
        $definitions['support.whatsapp'] = [
            'type' => SettingType::String,
            'rules' => ['nullable', 'string', 'max:30'],
            'default' => (string) config('tfn.whatsapp_number') ?: null,
            'description' => 'Student support WhatsApp number',
        ];

        // Online sessions: the meeting link is withheld from learners until this many minutes before the start.
        $definitions['schedule.link_visible_minutes_before'] = [
            'type' => SettingType::Integer,
            'rules' => ['required', 'integer', 'min:0', 'max:1440'],
            'default' => 30,
            'description' => 'Minutes before a class when learners can see its meeting link',
        ];

        // Points a learner earns for each kind of learning action. A change applies to later awards only.
        foreach (PointSource::cases() as $source) {
            $definitions[$source->settingKey()] = [
                'type' => SettingType::Integer,
                'rules' => ['required', 'integer', 'min:0', 'max:1000'],
                'default' => $source->defaultPoints(),
                'description' => 'Points for: '.str_replace('_', ' ', $source->value),
            ];
        }

        foreach (Integrations::ALL as $name => $integration) {
            $definitions["integrations.{$name}"] = [
                'type' => SettingType::Boolean,
                'rules' => ['required', 'boolean'],
                'default' => $integration['default'],
                'description' => $integration['label'].' integration enabled',
            ];
        }

        return self::withGroups($definitions);
    }

    /**
     * @param  array<string, array{type: SettingType, rules: list<mixed>, default: mixed, description: string}>  $definitions
     * @return array<string, array{group: string, type: SettingType, rules: list<mixed>, default: mixed, description: string}>
     */
    private static function withGroups(array $definitions): array
    {
        $result = [];

        foreach ($definitions as $key => $definition) {
            $result[$key] = ['group' => explode('.', $key, 2)[0], ...$definition];
        }

        return $result;
    }
}
