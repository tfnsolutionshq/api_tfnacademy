<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationChannel;
use Database\Factories\StudentProfileFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's own settings. A student without a row has these defaults.
 *
 * @property string $user_id
 * @property string|null $state
 * @property string|null $whatsapp
 * @property bool $notify_email
 * @property bool $notify_whatsapp
 * @property bool $notify_in_app
 * @property bool $leaderboard_visible
 */
class StudentProfile extends Model
{
    /** @use HasFactory<StudentProfileFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'state',
        'whatsapp',
        'notify_email',
        'notify_whatsapp',
        'notify_in_app',
        'leaderboard_visible',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'notify_email' => true,
        'notify_whatsapp' => true,
        'notify_in_app' => true,
        'leaderboard_visible' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notify_email' => 'boolean',
            'notify_whatsapp' => 'boolean',
            'notify_in_app' => 'boolean',
            'leaderboard_visible' => 'boolean',
        ];
    }

    /**
     * The stored profile, or an unsaved one holding the defaults.
     */
    public static function forUser(User $user): self
    {
        return self::query()->firstOrNew(['user_id' => $user->id]);
    }

    public function allows(NotificationChannel $channel): bool
    {
        return match ($channel) {
            NotificationChannel::Email => $this->notify_email,
            NotificationChannel::WhatsApp => $this->notify_whatsapp,
            NotificationChannel::InApp => $this->notify_in_app,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
