<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CorporateContentSection;
use Database\Factories\CorporateContentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Structured content blocks for the corporate training page (formats, customisation, who we train, process steps).
 *
 * @property string $id
 * @property CorporateContentSection $section
 * @property string $key
 * @property string $title
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_active
 * @property array<string, mixed>|null $metadata
 */
class CorporateContent extends Model
{
    /** @use HasFactory<CorporateContentFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'section',
        'key',
        'title',
        'description',
        'sort_order',
        'is_active',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'section' => CorporateContentSection::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /**
     * @param  Builder<CorporateContent>  $query
     * @return Builder<CorporateContent>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
