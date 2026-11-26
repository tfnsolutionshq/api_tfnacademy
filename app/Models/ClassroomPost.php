<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClassroomPostType;
use Carbon\CarbonInterface;
use Database\Factories\ClassroomPostFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A post or reply in a cohort's classroom. Removal is a flag, so moderation history is kept.
 *
 * @property string $id
 * @property string $cohort_id
 * @property string|null $parent_id
 * @property string|null $author_id
 * @property ClassroomPostType $type
 * @property string $body
 * @property bool $posted_as_admin
 * @property string|null $attachment_media_asset_id
 * @property CarbonInterface|null $pinned_at
 * @property CarbonInterface|null $removed_at
 * @property string|null $removed_by
 * @property string|null $remove_reason
 */
class ClassroomPost extends Model
{
    /** @use HasFactory<ClassroomPostFactory> */
    use HasFactory, HasUuids;

    public const ATTACHMENT_COLLECTION = 'classroom';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cohort_id',
        'parent_id',
        'author_id',
        'type',
        'body',
        'posted_as_admin',
        'attachment_media_asset_id',
        'pinned_at',
        'pinned_by',
        'removed_at',
        'removed_by',
        'remove_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ClassroomPostType::class,
            'posted_as_admin' => 'boolean',
            'pinned_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'attachment_media_asset_id');
    }

    /**
     * @return HasMany<ClassroomPost, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ClassroomLike, $this>
     */
    public function likes(): HasMany
    {
        return $this->hasMany(ClassroomLike::class);
    }
}
