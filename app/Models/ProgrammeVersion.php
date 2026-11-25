<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot of a programme's content at a published version.
 *
 * @property string $programme_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property string|null $published_by
 * @property CarbonInterface|null $created_at
 */
class ProgrammeVersion extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['programme_id', 'version', 'snapshot', 'published_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['version' => 'integer', 'snapshot' => 'array'];
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }
}
