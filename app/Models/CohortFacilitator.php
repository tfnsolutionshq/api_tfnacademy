<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FacilitatorRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user facilitating a cohort in a given capacity.
 *
 * @property string $cohort_id
 * @property string $user_id
 * @property FacilitatorRole $role
 */
class CohortFacilitator extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['cohort_id', 'user_id', 'role'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['role' => FacilitatorRole::class];
    }

    /**
     * @return BelongsTo<Cohort, $this>
     */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
