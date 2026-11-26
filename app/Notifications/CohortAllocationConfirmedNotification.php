<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use App\Models\Cohort;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Notifies a learner that they have been assigned to a cohort from the allocation queue.
 */
final class CohortAllocationConfirmedNotification extends TemplatedNotification
{
    public function __construct(
        public readonly Application $application,
        public readonly Cohort $cohort,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::CohortAllocated;
    }

    public function values(object $notifiable): array
    {
        $this->application->loadMissing('programme');

        return [
            'first_name' => self::firstName($this->application->name),
            'programme' => $this->application->programme->name ?? 'TFN Academy',
            'cohort_name' => $this->cohort->name,
            'start_date' => $this->cohort->start_date?->format('d F Y'),
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Hello %s,', $this->application->name);
    }

    protected function appendFixedLines(MailMessage $mail): void
    {
        $whatsapp = $this->cohort->whatsapp_link;

        if (is_string($whatsapp) && trim($whatsapp) !== '' && $whatsapp !== 'PLACEHOLDER') {
            $mail->line('Join your cohort WhatsApp community:')
                ->action('Join WhatsApp Group', trim($whatsapp));
        }
    }
}
