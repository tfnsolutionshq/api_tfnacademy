<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StartingPoint;
use App\Enums\TrainingEnvironment;
use Carbon\CarbonInterface;
use Database\Factories\WaitlistEntryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;

/**
 * A person who asked to be told about a programme. No payment, seat or account.
 *
 * @property string $id
 * @property string $programme_id
 * @property StartingPoint $starting_point
 * @property string $name
 * @property string $gender
 * @property CarbonInterface $dob
 * @property string|null $guardian_name
 * @property string|null $guardian_phone
 * @property string $email
 * @property string $phone
 * @property string $whatsapp
 * @property string $state
 * @property string|null $heard_about
 * @property TrainingEnvironment $environment
 * @property CarbonInterface $consent_at
 * @property string $consent_version
 * @property string|null $consent_ip
 * @property bool $marketing_consent
 * @property CarbonInterface $created_at
 */
class WaitlistEntry extends Model
{
    /** @use HasFactory<WaitlistEntryFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'programme_id', 'starting_point', 'name', 'gender', 'dob', 'guardian_name', 'guardian_phone', 'email',
        'phone', 'whatsapp', 'state', 'heard_about', 'environment', 'consent_at', 'consent_version', 'consent_ip',
        'marketing_consent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starting_point' => StartingPoint::class,
            'environment' => TrainingEnvironment::class,
            'dob' => 'date',
            'consent_at' => 'datetime',
            'marketing_consent' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class)->withTrashed();
    }
}
