<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationChannel;
use App\Enums\TemplateKey;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Notifications\EmailDeliveryChannel;
use App\Services\Notifications\InAppDeliveryChannel;
use App\Services\Notifications\WhatsAppDeliveryChannel;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use LogicException;

/**
 * A message whose wording and channels staff control. Subclasses supply the placeholder values and any fixed
 * lines (references, buttons) that must not be editable away.
 */
abstract class TemplatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * The built-in message this is, or null for a staff-created template.
     */
    public function templateKey(): ?TemplateKey
    {
        return null;
    }

    /**
     * Key recorded in the delivery log.
     */
    public function messageKey(): string
    {
        return (string) $this->templateKey()?->value;
    }

    protected function wording(): NotificationTemplate
    {
        $key = $this->templateKey() ?? throw new LogicException('A custom message must supply its own template.');

        return NotificationTemplate::forKey($key);
    }

    /**
     * @return array<string, string|null> placeholder => value
     */
    abstract public function values(object $notifiable): array;

    abstract protected function greeting(object $notifiable): string;

    protected function subjectSuffix(): string
    {
        return '';
    }

    protected function appendFixedLines(MailMessage $mail): void {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return array_map(static fn (NotificationChannel $channel): string => match ($channel) {
            NotificationChannel::Email => EmailDeliveryChannel::class,
            NotificationChannel::WhatsApp => WhatsAppDeliveryChannel::class,
            NotificationChannel::InApp => InAppDeliveryChannel::class,
        }, $this->wording()->enabledChannels());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $template = $this->wording();
        $values = $this->values($notifiable);

        $mail = (new MailMessage)
            ->subject(trim(TemplateRenderer::subject($template->subject, $values).' '.$this->subjectSuffix()))
            ->greeting(TemplateRenderer::escape($this->greeting($notifiable)));

        foreach (TemplateRenderer::body($template->body, $values, markdown: true) as $part) {
            if ($part['type'] === 'action') {
                $mail->action($part['text'], (string) $part['url']);
            } else {
                $mail->line($part['text']);
            }
        }

        $this->appendFixedLines($mail);

        return $mail;
    }

    /**
     * The same message for text channels.
     *
     * @return array{title: string, body: string}
     */
    public function plainText(object $notifiable): array
    {
        $template = $this->wording();
        $values = $this->values($notifiable);

        $lines = array_map(
            static fn (array $part): string => $part['type'] === 'action' ? "{$part['text']}: {$part['url']}" : $part['text'],
            TemplateRenderer::body($template->body, $values, markdown: false),
        );

        return [
            'title' => TemplateRenderer::subject($template->subject, $values),
            'body' => implode("\n", $lines),
        ];
    }

    /**
     * The student account behind the recipient, if there is one.
     */
    public function accountFor(object $notifiable): ?User
    {
        if ($notifiable instanceof User) {
            return $notifiable;
        }

        if (! $notifiable instanceof Application) {
            return null;
        }

        $userId = Enrolment::query()->where('application_id', $notifiable->id)->value('user_id');

        return $userId !== null
            ? User::query()->find($userId)
            : User::query()->students()->whereRaw('LOWER(email) = ?', [strtolower($notifiable->email)])->first();
    }

    public function phoneFor(object $notifiable): ?string
    {
        $phone = match (true) {
            $notifiable instanceof Application => $notifiable->whatsapp,
            $notifiable instanceof User => $notifiable->phone,
            default => null,
        };

        return is_string($phone) && trim($phone) !== '' ? trim($phone) : null;
    }

    protected static function firstName(?string $name): string
    {
        return Str::before(trim((string) $name).' ', ' ');
    }
}
