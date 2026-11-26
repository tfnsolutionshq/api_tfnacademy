<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\NotificationDeliveryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Outcome of sending one templated message on one channel: `sent`, `failed` or `skipped`.
 *
 * @property string $id
 * @property string $notification_id
 * @property string $template_key
 * @property string $channel
 * @property string|null $recipient
 * @property string $status
 * @property string|null $error
 * @property int $attempts
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class NotificationDelivery extends Model
{
    /** @use HasFactory<NotificationDeliveryFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'notification_id', 'template_key', 'channel', 'recipient_type', 'recipient_id', 'recipient', 'status', 'error', 'attempts',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['attempts' => 'integer'];
    }
}
