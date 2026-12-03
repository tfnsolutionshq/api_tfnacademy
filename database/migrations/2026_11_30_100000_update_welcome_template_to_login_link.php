<?php

declare(strict_types=1);

use App\Enums\TemplateKey;
use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * The welcome email now links to the login page instead of a set-password link. Only the untouched default
 * wording is replaced: wording edited by staff is left as it is.
 */
return new class extends Migration
{
    private const OLD_BODY = [
        'A student account has been created for you at TFN Academy.',
        'Programme: {{programme}}',
        'Set your password to access your student portal.',
        '{{login_link}}',
        'This link expires in 60 minutes. If it has expired, use "Forgot password" on the sign-in page.',
    ];

    private const NEW_BODY = [
        'A student account has been created for you at TFN Academy.',
        'Programme: {{programme}}',
        'Log in to access your student portal.',
        '{{login_link}}',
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
