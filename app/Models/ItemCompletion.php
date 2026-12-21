<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A learner has finished a content item (one per enrolment and item).
 *
 * @property string $enrolment_id
 * @property string $module_item_id
 * @property CarbonInterface $completed_at
 */
class ItemCompletion extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['enrolment_id', 'module_item_id', 'completed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
