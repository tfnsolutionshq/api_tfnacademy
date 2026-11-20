<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CorporateDeliveryPreference;
use App\Enums\CorporateRequestStatus;
use Carbon\CarbonInterface;
use Database\Factories\CorporateRequestFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Corporate training proposal request submitted by an organisation.
 *
 * @property string $id
 * @property string $reference
 * @property CorporateRequestStatus $status
 * @property string $organisation
 * @property string $industry
 * @property string $team_size
 * @property list<string> $training_areas
 * @property CorporateDeliveryPreference $delivery_preference
 * @property string $contact_name
 * @property string $email
 * @property string $phone
 * @property string $message
 * @property CarbonInterface|null $consent_at
 * @property string|null $consent_version
 * @property string|null $consent_ip
 * @property string|null $assigned_to
 * @property string|null $notes
 */
class CorporateRequest extends Model
{
    /** @use HasFactory<CorporateRequestFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'status',
        'organisation',
        'industry',
        'team_size',
        'training_areas',
        'delivery_preference',
        'contact_name',
        'email',
        'phone',
        'message',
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
            'status' => CorporateRequestStatus::class,
            'training_areas' => 'array',
            'delivery_preference' => CorporateDeliveryPreference::class,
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
}
