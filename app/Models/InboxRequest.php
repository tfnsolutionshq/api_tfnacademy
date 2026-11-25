<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InboxStatus;
use App\Enums\InboxType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A public form submission as the team works it: type, status, owner and notes.
 *
 * @property string $id
 * @property InboxType $type
 * @property InboxStatus $status
 * @property string $source_type
 * @property string $source_id
 * @property string $reference
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $subject
 * @property array<string, mixed> $payload
 * @property string|null $owner_id
 * @property CarbonInterface|null $resolved_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Model|null $source
 */
class InboxRequest extends Model
{
    use HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'status',
        'source_type',
        'source_id',
        'reference',
        'name',
        'email',
        'phone',
        'subject',
        'payload',
        'owner_id',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InboxType::class,
            'status' => InboxStatus::class,
            'payload' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<RequestNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(RequestNote::class);
    }

    public function moveTo(InboxStatus $status): void
    {
        $this->status = $status;
        $this->resolved_at = $status === InboxStatus::Resolved ? ($this->resolved_at ?? now('UTC')) : null;
        $this->save();
    }

    public function sourceStatus(): ?string
    {
        $status = $this->source?->getAttribute('status');

        return $status instanceof \BackedEnum ? (string) $status->value : null;
    }
}
