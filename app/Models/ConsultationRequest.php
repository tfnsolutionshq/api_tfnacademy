<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsultationStatus;
use Carbon\CarbonInterface;
use Database\Factories\ConsultationRequestFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Employer hire-talent consultation request.
 *
 * @property string $id
 * @property string $reference
 * @property ConsultationStatus $status
 * @property string $name
 * @property string $company
 * @property string $email
 * @property string $phone
 * @property string $need
 * @property string $engagement_type
 * @property string $budget_range
 * @property string $message
 * @property string|null $talent_id
 * @property string|null $talent_profile_id
 * @property string|null $talent_code
 * @property CarbonInterface|null $consent_at
 * @property string|null $consent_version
 * @property string|null $consent_ip
 * @property string|null $assigned_to
 * @property string|null $notes
 */
class ConsultationRequest extends Model
{
    /** @use HasFactory<ConsultationRequestFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'status',
        'name',
        'company',
        'email',
        'phone',
        'need',
        'engagement_type',
        'budget_range',
        'message',
        'talent_id',
        'talent_profile_id',
        'talent_code',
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
            'status' => ConsultationStatus::class,
            'consent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<TalentProfile, $this>
     */
    public function talentProfile(): BelongsTo
    {
        return $this->belongsTo(TalentProfile::class, 'talent_profile_id');
    }
}
