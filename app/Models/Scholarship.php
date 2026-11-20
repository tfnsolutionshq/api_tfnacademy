<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ScholarshipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Scholarship or bursary programme offered by TFN Academy.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property int $percent
 * @property string|null $icon
 * @property string|null $badge
 * @property string $description
 * @property list<string> $requirements
 * @property string $applicant_prompt
 * @property bool $requires_financial_circumstances
 * @property array<string, mixed>|null $eligibility_rule
 * @property int $sort_order
 * @property bool $is_draft_addition
 * @property bool $is_active
 */
class Scholarship extends Model
{
    /** @use HasFactory<ScholarshipFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'percent',
        'icon',
        'badge',
        'description',
        'requirements',
        'applicant_prompt',
        'requires_financial_circumstances',
        'eligibility_rule',
        'sort_order',
        'is_draft_addition',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'percent' => 'integer',
            'requirements' => 'array',
            'requires_financial_circumstances' => 'boolean',
            'eligibility_rule' => 'array',
            'sort_order' => 'integer',
            'is_draft_addition' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @param  Builder<Scholarship>  $query
     * @return Builder<Scholarship>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
