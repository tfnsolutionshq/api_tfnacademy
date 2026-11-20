<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LookupGroup;
use Database\Factories\LookupOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Controlled option list entry used by public forms and lookups endpoint.
 *
 * @property LookupGroup $group
 * @property array<string, mixed>|null $metadata
 */
class LookupOption extends Model
{
    /** @use HasFactory<LookupOptionFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'group',
        'code',
        'label',
        'is_enabled',
        'metadata',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'group' => LookupGroup::class,
            'is_enabled' => 'boolean',
            'metadata' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<LookupOption>  $query
     * @return Builder<LookupOption>
     */
    public function scopeForGroup(Builder $query, LookupGroup $group): Builder
    {
        return $query->where('group', $group->value)->orderBy('sort_order');
    }
}
