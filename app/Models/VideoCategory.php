<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VideoCategoryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Category for website videos. Videos refer to it by name (`videos.category`).
 *
 * @property string $id
 * @property string $name
 * @property int $sort_order
 */
class VideoCategory extends Model
{
    /** @use HasFactory<VideoCategoryFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'sort_order',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
