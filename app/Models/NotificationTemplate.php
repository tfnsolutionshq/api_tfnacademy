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
 * @property string $key A TemplateKey value for system messages, any other string for staff-created ones.
 * @property string|null $name
 * @property string|null $description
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
    protected $fillable = ['key', 'name', 'description', 'subject', 'body', 'channels', 'automatic_enabled'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channels' => 'array', 'automatic_enabled' => 'boolean'];
    }

    /**
     * The stored template, or the default wording if the row is missing.
     */
    public static function forKey(TemplateKey $key): self
    {
        return self::query()->where('key', $key->value)->first() ?? new self([
            'key' => $key->value,
            'subject' => $key->defaultSubject(),
            'body' => $key->defaultBody(),
            'channels' => $key->defaultChannels(),
            'automatic_enabled' => false,
        ]);
    }

    /**
     * The built-in message this row belongs to, or null for a staff-created template.
     */
    public function system(): ?TemplateKey
    {
        return TemplateKey::tryFrom($this->key);
    }

    public function label(): string
    {
        return $this->name ?? $this->system()?->label() ?? $this->key;
    }

    /**
     * @return list<string>
     */
    public function placeholders(): array
    {
        return $this->system()?->placeholders() ?? TemplateKey::CUSTOM_PLACEHOLDERS;
    }

    /**
     * @return list<NotificationChannel>
     */
    public function allowedChannels(): array
    {
        return $this->system()?->allowedChannels() ?? NotificationChannel::cases();
    }

    public function emailIsLocked(): bool
    {
        return $this->system()?->emailIsLocked() ?? false;
    }

    /**
     * @return list<NotificationChannel>
     */
    public function enabledChannels(): array
    {
        return array_values(array_filter(
            $this->allowedChannels(),
            fn (NotificationChannel $channel): bool => ($channel === NotificationChannel::Email && $this->emailIsLocked())
                || (bool) ($this->channels[$channel->value] ?? false),
        ));
    }
}
