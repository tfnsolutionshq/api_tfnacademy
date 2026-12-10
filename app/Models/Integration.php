<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IntegrationCategory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Details staff saved for a provider. Nothing reads these keys yet: the app still uses `.env`.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property IntegrationCategory $category
 * @property string|null $description
 * @property string|null $public_key
 * @property string|null $secret_key
 * @property string|null $webhook_url
 * @property bool $is_enabled
 */
class Integration extends Model
{
    use HasUuids;

    protected $fillable = [
        'key',
        'name',
        'category',
        'description',
        'public_key',
        'secret_key',
        'webhook_url',
        'is_enabled',
    ];

    protected $hidden = ['secret_key'];

    protected $attributes = ['is_enabled' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => IntegrationCategory::class,
            'secret_key' => 'encrypted',
            'is_enabled' => 'boolean',
        ];
    }
}
