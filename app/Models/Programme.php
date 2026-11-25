<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CohortStatus;
use App\Enums\ProgrammeStatus;
use Carbon\CarbonInterface;
use Database\Factories\ProgrammeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Training programme offered by TFN Academy.
 *
 * @property list<string> $tags
 * @property CarbonInterface|null $published_at
 * @property ProgrammeStatus $status
 * @property int $version
 * @property bool $is_kids
 * @property bool $show_price
 * @property int|null $price_override_kobo
 * @property string|null $syllabus_media_asset_id
 */
class Programme extends Model
{
    /** @use HasFactory<ProgrammeFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'slug',
        'name',
        'short_name',
        'icon',
        'tagline',
        'tags',
        'tools_text',
        'need_to_know',
        'able_to_do',
        'real_world_problem',
        'proof_project',
        'career_translation',
        'sort_order',
        'is_featured',
        'is_published',
        'published_at',
        'status',
        'version',
        'is_kids',
        'show_price',
        'price_override_kobo',
        'syllabus_media_asset_id',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'version' => 1,
        'is_kids' => false,
        'show_price' => true,
    ];

    /**
     * `status` is the admin-facing state; the live public site reads `is_published`, so the two always move together.
     */
    protected static function booted(): void
    {
        static::saving(function (Programme $programme): void {
            if ($programme->isDirty('status')) {
                $programme->is_published = $programme->status === ProgrammeStatus::Published;
            } elseif ($programme->isDirty('is_published')) {
                $programme->status = $programme->is_published ? ProgrammeStatus::Published : ProgrammeStatus::Draft;
            }

            if ($programme->isDirty('status') && $programme->status === ProgrammeStatus::Published && $programme->published_at === null) {
                $programme->published_at = now('UTC');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'sort_order' => 'integer',
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'status' => ProgrammeStatus::class,
            'version' => 'integer',
            'is_kids' => 'boolean',
            'show_price' => 'boolean',
            'price_override_kobo' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProgrammeCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProgrammeCategory::class, 'category_id');
    }

    /**
     * @return HasMany<ProgrammeLevel, $this>
     */
    public function levels(): HasMany
    {
        return $this->hasMany(ProgrammeLevel::class)->orderBy('sort_order');
    }

    /**
     * @return BelongsToMany<Certification, $this>
     */
    public function certifications(): BelongsToMany
    {
        return $this->belongsToMany(Certification::class, 'programme_certification')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * @return HasMany<Cohort, $this>
     */
    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class);
    }

    /**
     * @return HasMany<Cohort, $this>
     */
    public function openCohorts(): HasMany
    {
        return $this->hasMany(Cohort::class)
            ->where('status', CohortStatus::Open->value)
            ->orderByRaw('CASE WHEN start_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('start_date')
            ->orderBy('created_at');
    }

    /**
     * @return HasOne<Cohort, $this>
     */
    public function openCohort(): HasOne
    {
        return $this->hasOne(Cohort::class)
            ->where('status', CohortStatus::Open->value)
            ->orderByRaw('CASE WHEN start_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('start_date')
            ->orderBy('created_at');
    }

    /**
     * @return HasMany<ProgrammeVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ProgrammeVersion::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function syllabusFile(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'syllabus_media_asset_id');
    }

    /**
     * @param  Builder<Programme>  $query
     * @return Builder<Programme>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * @param  Builder<Programme>  $query
     * @return Builder<Programme>
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }
}
