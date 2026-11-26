<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasPublicMedia;
use Database\Factories\TestimonialFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Student testimonial displayed on public pages.
 *
 * @property string $id
 * @property string $student_name
 * @property string|null $programme_id
 * @property string $programme_label
 * @property string $quote
 * @property bool $is_published
 * @property int $sort_order
 * @property string|null $photo_path
 * @property string|null $photo_media_asset_id
 */
class Testimonial extends Model implements HasPublicMedia
{
    /** @use HasFactory<TestimonialFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_name',
        'programme_id',
        'programme_label',
        'quote',
        'is_published',
        'sort_order',
        'photo_path',
        'photo_media_asset_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'photo_media_asset_id');
    }

    public function photoUrl(): ?string
    {
        $path = trim((string) $this->photo_path);

        if ($path === '') {
            return null;
        }

        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
            ? $path
            : Storage::disk((string) config('tfn.public_media_disk', 'public'))->url($path);
    }

    public function mediaIdColumn(): string
    {
        return 'photo_media_asset_id';
    }

    public function publicPathColumn(): string
    {
        return 'photo_path';
    }

    public function isPubliclyLive(): bool
    {
        return (bool) $this->is_published && ! $this->trashed();
    }

    /**
     * @param  Builder<Testimonial>  $query
     * @return Builder<Testimonial>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
