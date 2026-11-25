<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DataExportStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A queued file export requested by a staff member.
 *
 * @property string $id
 * @property string $type
 * @property DataExportStatus $status
 * @property array<string, mixed>|null $parameters
 * @property int|null $row_count
 * @property string|null $media_asset_id
 * @property string|null $requested_by
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface|null $created_at
 */
class DataExport extends Model
{
    use HasUuids;

    /**
     * Media collection reserved for export files: downloading one needs the export permission, not media access.
     */
    public const COLLECTION = 'data-exports';

    public const TYPE_PAYMENTS = 'payments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'status',
        'parameters',
        'row_count',
        'media_asset_id',
        'requested_by',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DataExportStatus::class,
            'parameters' => 'array',
            'row_count' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class);
    }
}
