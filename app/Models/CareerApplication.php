<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CareerApplicationStatus;
use Carbon\CarbonInterface;
use Database\Factories\CareerApplicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Job or volunteer application submitted via the careers page.
 *
 * @property string $id
 * @property string $reference
 * @property CareerApplicationStatus $status
 * @property string $role_code
 * @property string|null $career_role_id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string|null $link
 * @property string|null $cv_path
 * @property string $message
 * @property CarbonInterface|null $consent_at
 * @property string|null $consent_version
 * @property string|null $consent_ip
 * @property string|null $assigned_to
 * @property string|null $notes
 */
class CareerApplication extends Model
{
    /** @use HasFactory<CareerApplicationFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'status',
        'role_code',
        'career_role_id',
        'name',
        'email',
        'phone',
        'link',
        'cv_path',
        'message',
        'consent_at',
        'consent_version',
        'consent_ip',
        'assigned_to',
        'notes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'cv_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CareerApplicationStatus::class,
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
     * @return BelongsTo<CareerRole, $this>
     */
    public function careerRole(): BelongsTo
    {
        return $this->belongsTo(CareerRole::class, 'career_role_id');
    }
}
