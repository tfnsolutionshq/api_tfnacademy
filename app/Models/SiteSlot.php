<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SiteSlotFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Named frontend media slot mapped optionally to a MediaAsset.
 *
 * @property string $id
 * @property string $slot_key
 * @property string|null $label
 * @property string|null $section
 * @property string|null $media_asset_id
 * @property string|null $alt_text
 * @property-read MediaAsset|null $mediaAsset
 */
class SiteSlot extends Model
{
    /** @use HasFactory<SiteSlotFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slot_key',
        'label',
        'section',
        'media_asset_id',
        'alt_text',
    ];

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    public function resolvedUrl(): ?string
    {
        return $this->mediaAsset?->publicUrl();
    }
}
