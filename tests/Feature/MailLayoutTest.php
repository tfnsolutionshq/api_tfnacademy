<?php

declare(strict_types=1);

use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ContactMessageConfirmationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Markdown;

beforeEach(function (): void {
    config(['app.name' => 'TFN Academy API']);
});

function renderedContactEmail(): string
{
    $message = ContactMessage::factory()->create();

    return (string) (new ContactMessageConfirmationNotification($message))->toMail($message)->render();
}

test('emails use the shared TFN layout with the default brand, not the app name', function (): void {
    $html = renderedContactEmail();

    expect($html)->toContain('TFN Academy', 'background-color: #0f172a')
        ->not->toContain('TFN Academy API')
        ->not->toContain('Laravel Logo')
        ->and($html)->toContain('The TFN Academy Team');
});

test('framework emails such as password reset use the same layout', function (): void {
    $html = (string) (new ResetPassword('token'))->toMail(User::factory()->create())->render();

    expect($html)->toContain('background-color: #0f172a', 'The TFN Academy Team')->not->toContain('TFN Academy API');
});

test('admin settings and the configured logo change every email, including the plain text part', function (): void {
    foreach (['profile.name' => 'TFN Test Academy', 'branding.primary_color' => '#aa0000', 'contact_email' => 'help@example.com'] as $key => $value) {
        Setting::factory()->create(['key' => $key, 'value' => $value, 'type' => 'string']);
    }
    config(['mail.brand.logo_url' => 'https://example.com/logo.png']);

    expect(renderedContactEmail())->toContain('TFN Test Academy', 'background-color: #aa0000', 'help@example.com', 'https://example.com/logo.png');

    $message = ContactMessage::factory()->create();
    $mail = (new ContactMessageConfirmationNotification($message))->toMail($message);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain('TFN Test Academy', 'help@example.com');
});

test('a colour that is not a plain hex value is ignored', function (): void {
    Setting::factory()->create(['key' => 'branding.primary_color', 'value' => 'red; display:none', 'type' => 'string']);

    expect(renderedContactEmail())->toContain('background-color: #0f172a')->not->toContain('display:none');
});

test('no notification bypasses the shared layout', function (): void {
    foreach (glob(app_path('Notifications/*.php')) ?: [] as $file) {
        expect((string) file_get_contents($file))->not->toMatch('/->(view|markdown|template|theme)\(/', basename($file));
    }
});
