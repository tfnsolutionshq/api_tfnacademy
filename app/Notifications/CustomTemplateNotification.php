<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\NotificationTemplate;

/**
 * A staff-created template sent by hand. The wording is copied in, so editing or deleting the template
 * does not change a message already queued.
 */
final class CustomTemplateNotification extends TemplatedNotification
{
    /**
     * @param  array<string, bool>  $channels
     */
    public function __construct(
        private readonly string $key,
        private readonly string $subject,
        private readonly string $body,
        private readonly array $channels,
        private readonly ?string $programme = null,
        private readonly ?string $cohortName = null,
        private readonly ?string $startDate = null,
    ) {}

    public function messageKey(): string
    {
        return $this->key;
    }

    protected function wording(): NotificationTemplate
    {
        return new NotificationTemplate([
            'key' => $this->key,
            'subject' => $this->subject,
            'body' => $this->body,
            'channels' => $this->channels,
        ]);
    }

    public function values(object $notifiable): array
    {
        return [
            'first_name' => self::firstName((string) data_get($notifiable, 'name')),
            'programme' => $this->programme,
            'cohort_name' => $this->cohortName,
            'start_date' => $this->startDate,
            'login_link' => rtrim((string) config('app.frontend_url'), '/').'/login',
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Hello %s,', self::firstName((string) data_get($notifiable, 'name')));
    }
}
