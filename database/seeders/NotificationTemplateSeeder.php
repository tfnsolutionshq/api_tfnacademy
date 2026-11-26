<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TemplateKey;
use App\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

/**
 * Creates any missing template with its default wording. Never overwrites staff edits.
 */
class NotificationTemplateSeeder extends Seeder
{
    public static function seed(): void
    {
        foreach (TemplateKey::cases() as $key) {
            NotificationTemplate::query()->firstOrCreate(
                ['key' => $key->value],
                [
                    'subject' => $key->defaultSubject(),
                    'body' => $key->defaultBody(),
                    'channels' => $key->defaultChannels(),
                    'automatic_enabled' => false,
                ],
            );
        }
    }

    public function run(): void
    {
        self::seed();
    }
}
