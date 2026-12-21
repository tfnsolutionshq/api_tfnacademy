<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PointSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One award in the points ledger. Unique per enrolment, source type and source id.
 *
 * @property string $id
 * @property string $enrolment_id
 * @property PointSource $source_type
 * @property string $source_id
 * @property int $points
 * @property CarbonInterface $awarded_at
 */
class PointAward extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['enrolment_id', 'source_type', 'source_id', 'points', 'awarded_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_type' => PointSource::class,
            'points' => 'integer',
            'awarded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Enrolment, $this>
     */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }
}
