<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CareerRoleStatus;
use Database\Factories\CareerRoleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Open or closed staff/volunteer role advertised on the Careers page.
 *
 * @property string $id
 * @property string $code
 * @property string $title
 * @property string $department
 * @property string $employment_type
 * @property string $location
 * @property string $summary
 * @property list<string> $responsibilities
 * @property list<string> $requirements
 * @property CareerRoleStatus $status
 * @property int $sort_order
 */
class CareerRole extends Model
{
    /** @use HasFactory<CareerRoleFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'title',
        'department',
        'employment_type',
        'location',
        'summary',
        'responsibilities',
        'requirements',
        'status',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'responsibilities' => 'array',
            'requirements' => 'array',
            'status' => CareerRoleStatus::class,
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<CareerApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(CareerApplication::class, 'career_role_id');
    }

    /**
     * @param  Builder<CareerRole>  $query
     * @return Builder<CareerRole>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', CareerRoleStatus::Open->value);
    }
}
