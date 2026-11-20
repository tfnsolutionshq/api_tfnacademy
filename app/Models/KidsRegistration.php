<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KidsRegistrationStatus;
use Carbon\CarbonInterface;
use Database\Factories\KidsRegistrationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Parent or guardian registration of interest for a Kids & Teens programme.
 *
 * @property string $id
 * @property string $reference
 * @property KidsRegistrationStatus $status
 * @property string $kids_programme_id
 * @property string $parent_name
 * @property string $child_first_name
 * @property string $email
 * @property string $phone
 * @property string $age_group
 * @property CarbonInterface $consent_at
 * @property string $consent_version
 * @property string|null $consent_ip
 * @property string|null $assigned_to
 * @property string|null $notes
 */
class KidsRegistration extends Model
{
    /** @use HasFactory<KidsRegistrationFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'status',
        'kids_programme_id',
        'parent_name',
        'child_first_name',
        'email',
        'phone',
        'age_group',
        'consent_at',
        'consent_version',
        'consent_ip',
        'assigned_to',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => KidsRegistrationStatus::class,
            'consent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<KidsProgramme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(KidsProgramme::class, 'kids_programme_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
