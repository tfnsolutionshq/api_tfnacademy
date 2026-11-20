<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContactMessageStatus;
use Carbon\CarbonInterface;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * Public contact enquiry message submitted through the website.
 *
 * @property string $id
 * @property string $reference
 * @property ContactMessageStatus $status
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $topic
 * @property string $message
 * @property CarbonInterface|null $replied_at
 * @property string|null $replied_by
 * @property string|null $reply_note
 * @property CarbonInterface|null $consent_at
 * @property string|null $consent_version
 * @property string|null $consent_ip
 * @property string|null $assigned_to
 * @property string|null $notes
 */
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'status',
        'name',
        'email',
        'phone',
        'topic',
        'message',
        'replied_at',
        'replied_by',
        'reply_note',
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
            'status' => ContactMessageStatus::class,
            'replied_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }
}
