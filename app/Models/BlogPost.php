<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasPublicMedia;
use App\Enums\BlogPostStatus;
use App\Support\ReadTimeCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\BlogPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Blog article with structured JSON content blocks and scheduled publishing support.
 *
 * @property string $id
 * @property string $slug
 * @property string $title
 * @property string $excerpt
 * @property string $category_id
 * @property list<array<string, mixed>> $body
 * @property string|null $cover_path
 * @property string|null $cover_icon
 * @property BlogPostStatus $status
 * @property CarbonInterface|null $published_at
 * @property string $author_name
 * @property int $read_time
 */
class BlogPost extends Model implements HasPublicMedia
{
    /** @use HasFactory<BlogPostFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'title',
        'excerpt',
        'category_id',
        'body',
        'cover_path',
        'cover_media_asset_id',
        'cover_icon',
        'status',
        'published_at',
        'author_name',
        'read_time',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'cover_path',
    ];

    protected static function booted(): void
    {
        static::saving(function (BlogPost $post): void {
            if ($post->read_time <= 0 || ($post->isDirty('body') && ! $post->isDirty('read_time'))) {
                $post->read_time = ReadTimeCalculator::minutesFromBody($post->body ?? []);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'array',
            'status' => BlogPostStatus::class,
            'published_at' => 'datetime',
            'read_time' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<BlogCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    /**
     * Publicly visible posts must be published and have reached their publication time.
     *
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', BlogPostStatus::Published->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', CarbonImmutable::now('UTC'));
    }

    public function coverUrl(): ?string
    {
        if ($this->cover_path === null || trim($this->cover_path) === '') {
            return null;
        }

        $path = trim($this->cover_path);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $disk = (string) config('tfn.public_media_disk', 'public');

        return Storage::disk($disk)->url($path);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_asset_id');
    }

    public function mediaIdColumn(): string
    {
        return 'cover_media_asset_id';
    }

    public function publicPathColumn(): string
    {
        return 'cover_path';
    }

    public function isPubliclyLive(): bool
    {
        return $this->status === BlogPostStatus::Published
            && $this->published_at !== null
            && $this->published_at->lte(CarbonImmutable::now('UTC'))
            && ! $this->trashed();
    }

    public function readTimeLabel(): string
    {
        return sprintf('%d min read', max(1, $this->read_time));
    }
}
