<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentEventType;
use Database\Factories\PaymentEventFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only audit log of every payment state change and gateway event.
 *
 * @property string $id
 * @property string $payment_id
 * @property PaymentEventType $event
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string|null $gateway_event_id
 * @property string|null $actor_id
 * @property array<string, mixed>|null $metadata
 */
class PaymentEvent extends Model
{
    /** @use HasFactory<PaymentEventFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'payment_id',
        'event',
        'from_status',
        'to_status',
        'gateway_event_id',
        'actor_id',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => PaymentEventType::class,
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Payment events are append-only and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Payment events are append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
