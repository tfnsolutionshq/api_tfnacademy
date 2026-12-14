<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasPublicMedia;
use App\Enums\PublishState;
use Carbon\CarbonInterface;
use Database\Factories\VideoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Website video. The file is public only while the video is published.
 *
 * @property string $id
 * @property string $title
 * @property string|null $category
 * @property string|null $icon
 * @property string|null $description
 * @property PublishState $status
 * @property string|null $media_asset_id
 * @property string|null $public_path
 * @property CarbonInterface|null $published_at
 * @property int $sort_order
 */
class Video extends Model implements HasPublicMedia
{
    /** @use HasFactory<VideoFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'category',
        'icon',
        'description',
        'status',
        'media_asset_id',
        'published_at',
        'sort_order',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PublishState::class,
            'published_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    /**
     * Publicly visible videos are published and have a file.
     *
     * @param  Builder<Video>  $query
     * @return Builder<Video>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', PublishState::Published->value)->whereNotNull('public_path');
    }

    public function fileUrl(): ?string
    {
        return $this->public_path !== null
            ? Storage::disk((string) config('tfn.public_media_disk', 'public'))->url($this->public_path)
            : null;
    }

    public function mediaIdColumn(): string
    {
        return 'media_asset_id';
    }

    public function publicPathColumn(): string
    {
        return 'public_path';
    }

    public function isPubliclyLive(): bool
    {
        return $this->status === PublishState::Published && ! $this->trashed();
    }
}
