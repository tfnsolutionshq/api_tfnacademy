<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\TemplateKey;
use Database\Factories\NotificationTemplateFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff-editable wording and channel choice for one message.
 *
 * @property string $id
 * @property TemplateKey $key
 * @property string $subject
 * @property string $body
 * @property array<string, bool> $channels
 * @property bool $automatic_enabled
 */
class NotificationTemplate extends Model
{
    /** @use HasFactory<NotificationTemplateFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['key', 'subject', 'body', 'channels', 'automatic_enabled'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['key' => TemplateKey::class, 'channels' => 'array', 'automatic_enabled' => 'boolean'];
    }

    /**
     * The stored template, or the default wording if the row is missing.
     */
    public static function forKey(TemplateKey $key): self
    {
        return self::query()->where('key', $key->value)->first() ?? new self([
            'key' => $key,
            'subject' => $key->defaultSubject(),
            'body' => $key->defaultBody(),
            'channels' => $key->defaultChannels(),
            'automatic_enabled' => false,
        ]);
    }

    /**
     * @return list<NotificationChannel>
     */
    public function enabledChannels(): array
    {
        return array_values(array_filter(
            $this->key->allowedChannels(),
            fn (NotificationChannel $channel): bool => ($channel === NotificationChannel::Email && $this->key->emailIsLocked())
                || (bool) ($this->channels[$channel->value] ?? false),
        ));
    }
}
