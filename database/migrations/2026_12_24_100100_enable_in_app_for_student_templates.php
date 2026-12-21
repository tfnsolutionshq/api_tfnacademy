<?php

declare(strict_types=1);

use App\Enums\TemplateKey;
use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * The payment receipt, cohort allocation and certificate messages now also appear in the learner's own notification
 * list. Only a row whose channels are still the shipped default is changed: a row staff have set up is left alone.
 */
return new class extends Migration
{
    private const KEYS = [TemplateKey::PaymentReceipt, TemplateKey::CohortAllocated, TemplateKey::CertificateIssued];

    public function up(): void
    {
        $this->switch(['email' => true, 'whatsapp' => false, 'in_app' => false], true);
    }

    public function down(): void
    {
        $this->switch(['email' => true, 'whatsapp' => false, 'in_app' => true], false);
    }

    /**
     * @param  array<string, bool>  $from
     */
    private function switch(array $from, bool $inApp): void
    {
        foreach (self::KEYS as $key) {
            $template = NotificationTemplate::query()->where('key', $key->value)->first();

            if ($template !== null && $template->channels == $from) {
                $template->update(['channels' => [...$from, 'in_app' => $inApp]]);
            }
        }
    }
};
