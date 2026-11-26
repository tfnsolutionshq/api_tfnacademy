<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasPublicMedia;
use App\Enums\TalentAvailability;
use Carbon\CarbonInterface;
use Database\Factories\TalentProfileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Graduate profile published on the Hire Talent directory with written consent.
 *
 * @property string $id
 * @property string $code
 * @property string $programme_id
 * @property string $name
 * @property string $role_title
 * @property list<string> $skills
 * @property TalentAvailability $availability
 * @property string $bio
 * @property string $signature_project
 * @property string|null $photo_path
 * @property CarbonInterface|null $consent_given_at
 * @property bool $is_published
 * @property int $sort_order
 * @property string|null $user_id
 * @property string|null $photo_media_asset_id
 */
class TalentProfile extends Model implements HasPublicMedia
{
    /** @use HasFactory<TalentProfileFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'programme_id',
        'name',
        'role_title',
        'skills',
        'availability',
        'bio',
        'signature_project',
        'photo_path',
        'consent_given_at',
        'is_published',
        'sort_order',
        'user_id',
        'photo_media_asset_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'photo_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'skills' => 'array',
            'availability' => TalentAvailability::class,
            'consent_given_at' => 'datetime',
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
     * The graduate's own account, when linked. Only they can change consent once it is.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'photo_media_asset_id');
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
        return (bool) $this->is_published && $this->consent_given_at !== null && ! $this->trashed();
    }

    /**
     * @return HasMany<ConsultationRequest, $this>
     */
    public function consultationRequests(): HasMany
    {
        return $this->hasMany(ConsultationRequest::class, 'talent_profile_id');
    }

    /**
     * Publicly visible profiles must be both published and have recorded consent.
     *
     * @param  Builder<TalentProfile>  $query
     * @return Builder<TalentProfile>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('is_published', true)
            ->whereNotNull('consent_given_at');
    }

    public function photoUrl(): ?string
    {
        if ($this->photo_path === null || trim($this->photo_path) === '') {
            return null;
        }

        $path = trim($this->photo_path);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $disk = (string) config('tfn.public_media_disk', 'public');

        return Storage::disk($disk)->url($path);
    }
}
