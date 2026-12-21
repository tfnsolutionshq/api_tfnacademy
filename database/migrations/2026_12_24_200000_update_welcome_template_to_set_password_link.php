<?php

declare(strict_types=1);

use App\Enums\TemplateKey;
use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * The welcome email's button now says "Set your password" and links to the front end's set-password page.
 * Only the untouched default wording is replaced: wording edited by staff is left as it is (the email adds the
 * button itself when the placeholder is missing).
 */
return new class extends Migration
{
    private const OLD_BODY = [
        'A student account has been created for you at TFN Academy.',
        'Programme: {{programme}}',
        'Log in to access your student portal.',
        '{{login_link}}',
    ];

    private const NEW_BODY = [
        'A student account has been created for you at TFN Academy.',
        'Programme: {{programme}}',
        'Set your password to access your student portal.',
        '{{set_password_link}}',
    ];

    public function up(): void
    {
        $this->replace(self::OLD_BODY, self::NEW_BODY);
    }

    public function down(): void
    {
        $this->replace(self::NEW_BODY, self::OLD_BODY);
    }

    /**
     * @param  list<string>  $from
     * @param  list<string>  $to
     */
    private function replace(array $from, array $to): void
    {
        $template = NotificationTemplate::query()->where('key', TemplateKey::Welcome->value)->first();

        if ($template !== null && str_replace("\r\n", "\n", $template->body) === implode("\n", $from)) {
            $template->update(['body' => implode("\n", $to)]);
        }
    }
};
