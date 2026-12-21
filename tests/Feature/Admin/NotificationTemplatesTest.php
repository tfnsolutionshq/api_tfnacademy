<?php

declare(strict_types=1);

use App\Enums\EnrolmentStatus;
use App\Enums\TemplateKey;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\NotificationDelivery;
use App\Models\NotificationTemplate;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CohortAllocationConfirmedNotification;
use App\Notifications\CustomTemplateNotification;
use App\Notifications\PaymentWindowReminderNotification;
use App\Notifications\SessionReminderNotification;
use App\Notifications\StudentInvitationNotification;
use App\Services\WhatsApp\WhatsAppSender;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

function messageTemplate(TemplateKey $key): NotificationTemplate
{
    return NotificationTemplate::query()->where('key', $key->value)->firstOrFail();
}

function useChannels(TemplateKey $key, bool $email = true, bool $whatsapp = false, bool $inApp = false): void
{
    messageTemplate($key)->update(['channels' => ['email' => $email, 'whatsapp' => $whatsapp, 'in_app' => $inApp]]);
}

/**
 * @return array{Application, Cohort}
 */
function allocationFixture(string $name = 'Ada Obi'): array
{
    $cohort = Cohort::factory()->create(['name' => 'Cohort 7', 'start_date' => '2027-01-12']);

    return [Application::factory()->create(['name' => $name, 'cohort_id' => $cohort->id]), $cohort];
}

/* ---- rendering ---- */

test('placeholders are replaced, empty lines dropped and link lines become buttons', function (): void {
    $parts = TemplateRenderer::body(
        "Hi {{first_name}}\nStarts {{start_date}}\n{{cert_link}}\nSee {{ unknown_thing }}",
        ['first_name' => 'Ada', 'start_date' => null, 'cert_link' => 'https://x.test/a_b'],
        markdown: true,
    );

    expect($parts)->toBe([
        ['type' => 'line', 'text' => 'Hi Ada', 'url' => null],
        ['type' => 'action', 'text' => 'Verify your certificate', 'url' => 'https://x.test/a_b'],
    ]);
});

test('a value from a public form cannot add a link to an email', function (): void {
    [$application, $cohort] = allocationFixture('[click](https://evil.test) Obi');
    messageTemplate(TemplateKey::CohortAllocated)->update(['body' => 'Hello {{first_name}}']);

    $html = (string) (new CohortAllocationConfirmedNotification($application, $cohort))->toMail($application)->render();

    expect($html)->not->toContain('href="https://evil.test"');
});

test('an edited template changes the email that is sent, and fixed lines remain', function (): void {
    [$application, $cohort] = allocationFixture();
    $cohort->update(['whatsapp_link' => 'https://chat.whatsapp.com/abc']);
    messageTemplate(TemplateKey::CohortAllocated)->update([
        'subject' => 'You are in {{cohort_name}}',
        'body' => 'Dear {{first_name}}, welcome to {{programme}} from {{start_date}}.',
    ]);

    $mail = (new CohortAllocationConfirmedNotification($application, $cohort))->toMail($application);

    expect($mail->subject)->toBe('You are in Cohort 7')
        ->and($mail->introLines[0])->toBe("Dear Ada, welcome to {$application->programme->name} from 12 January 2027.")
        ->and($mail->actionUrl)->toBe('https://chat.whatsapp.com/abc');
});

test('the welcome email has a set-password button for the frontend', function (): void {
    config(['app.frontend_url' => 'http://localhost:5173']);
    $student = userWithRole('student', ['name' => 'Ada Obi', 'email' => 'ada+test@example.com']);
    $mail = (new StudentInvitationNotification('tok123'))->toMail($student);

    expect($mail->greeting)->toBe('Welcome, Ada Obi!')
        ->and($mail->actionText)->toBe('Set your password')
        ->and($mail->actionUrl)->toBe('http://localhost:5173/set-password?token=tok123&email=ada%2Btest%40example.com')
        // No programme, so that line is left out.
        ->and(implode(' ', [...$mail->introLines, ...$mail->outroLines]))->not->toContain('Programme:');
});

test('the welcome email still gets its set-password button when staff edited the wording without it', function (): void {
    config(['app.frontend_url' => 'http://localhost:5173']);
    messageTemplate(TemplateKey::Welcome)->update(['body' => "Hi {{first_name}}\n{{login_link}}"]);
    $student = userWithRole('student', ['email' => 'ada@example.com']);

    $mail = (new StudentInvitationNotification('tok123'))->toMail($student);

    expect($mail->actionText)->toBe('Set your password')
        ->and($mail->actionUrl)->toBe('http://localhost:5173/set-password?token=tok123&email=ada%40example.com');
});

test('the forgot-password email links to the frontend reset page', function (): void {
    config(['app.frontend_url' => 'http://localhost:5173']);
    Notification::fake();
    $student = userWithRole('student', ['email' => 'ada@example.com']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $student->email])->assertOk();

    Notification::assertSentTo($student, ResetPassword::class, function (ResetPassword $n) use ($student): bool {
        $url = (new ReflectionClass(ResetPassword::class))->getProperty('createUrlCallback')->getValue();

        return str_starts_with((string) $url($student, $n->token), 'http://localhost:5173/reset-password?token='.$n->token.'&email=ada%40example.com');
    });
});

/* ---- delivery ---- */

test('delivery is queued, one job per enabled channel', function (): void {
    Queue::fake();
    useChannels(TemplateKey::CohortAllocated, email: true, inApp: true);
    [$application, $cohort] = allocationFixture();

    $application->notify(new CohortAllocationConfirmedNotification($application, $cohort));

    Queue::assertPushed(SendQueuedNotifications::class, 2);
    expect(NotificationDelivery::query()->count())->toBe(0);
});

test('sent messages are logged without their content', function (): void {
    $student = userWithRole('student', ['email' => 'ada@example.com']);
    $student->notify(new StudentInvitationNotification('secret-token'));

    $delivery = NotificationDelivery::query()->sole();

    expect($delivery->status)->toBe('sent')
        ->and($delivery->channel)->toBe('email')
        ->and($delivery->recipient)->toBe('a***@example.com')
        ->and(json_encode($delivery->toArray()))->not->toContain('secret-token');
});

test('a failed delivery is logged and rethrown so the queue retries it', function (): void {
    config(['mail.default' => 'broken-mailer']);
    [$application, $cohort] = allocationFixture();
    $notification = new CohortAllocationConfirmedNotification($application, $cohort);

    expect(fn () => $application->notify($notification))->toThrow(InvalidArgumentException::class);

    $delivery = NotificationDelivery::query()->sole();
    expect($delivery->status)->toBe('failed')
        ->and($delivery->error)->not->toBeNull()
        ->and($delivery->attempts)->toBe(1)
        ->and($notification->tries)->toBe(3);
});

test('whatsapp is skipped without a provider and sent once one exists and it is switched on', function (): void {
    useChannels(TemplateKey::CohortAllocated, email: false, whatsapp: true);
    [$application, $cohort] = allocationFixture();

    $application->notify(new CohortAllocationConfirmedNotification($application, $cohort));
    expect(NotificationDelivery::query()->sole()->status)->toBe('skipped');

    $sender = new class implements WhatsAppSender
    {
        /** @var list<array{string, string}> */
        public array $sent = [];

        public function configured(): bool
        {
            return true;
        }

        public function send(string $phone, string $text): void
        {
            $this->sent[] = [$phone, $text];
        }
    };
    app()->instance(WhatsAppSender::class, $sender);
    Setting::factory()->create(['key' => 'integrations.whatsapp', 'value' => 'true', 'type' => 'boolean']);

    $application->notify(new CohortAllocationConfirmedNotification($application, $cohort));

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0][0])->toBe($application->whatsapp)
        ->and($sender->sent[0][1])->toContain('Cohort 7');
});

test('in-app messages reach the student, who can read only their own', function (): void {
    useChannels(TemplateKey::CohortAllocated, email: false, inApp: true);
    [$application, $cohort] = allocationFixture();
    $student = userWithRole('student', ['email' => $application->email]);
    $other = userWithRole('student');

    $application->notify(new CohortAllocationConfirmedNotification($application, $cohort));

    $this->getJson('/api/v1/me/notifications')->assertUnauthorized();

    Sanctum::actingAs($other, ['*']);
    $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(0, 'data');

    Sanctum::actingAs($student, ['*']);
    $response = $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('unread_count', 1);
    $id = (string) $response->json('data.0.id');
    expect($response->json('data.0.payload.title'))->toBe('Cohort Confirmed — Cohort 7');

    Sanctum::actingAs($other, ['*']);
    $this->postJson("/api/v1/me/notifications/{$id}/read")->assertNotFound();

    Sanctum::actingAs($student, ['*']);
    $this->postJson("/api/v1/me/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read', true);
    $this->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 0);
});

test('an applicant without an account is recorded as skipped for in-app', function (): void {
    useChannels(TemplateKey::CohortAllocated, email: false, inApp: true);
    [$application, $cohort] = allocationFixture();

    $application->notify(new CohortAllocationConfirmedNotification($application, $cohort));

    expect(NotificationDelivery::query()->sole()->status)->toBe('skipped');
});

/* ---- scheduled reminders ---- */

test('scheduled reminders are off until switched on, then sent once', function (): void {
    Notification::fake();
    $this->travelTo('2027-03-15 08:00:00');
    $cohort = Cohort::factory()->create(['status' => 'running']);
    $active = Enrolment::factory()->create(['cohort_id' => $cohort->id, 'status' => EnrolmentStatus::Active]);
    Enrolment::factory()->create(['cohort_id' => $cohort->id, 'status' => EnrolmentStatus::Withdrawn]);
    ClassSession::factory()->create(['cohort_id' => $cohort->id, 'starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(7)]);
    ClassSession::factory()->create(['cohort_id' => $cohort->id, 'starts_at' => now()->addHours(30), 'ends_at' => now()->addHours(32)]);
    $payment = Payment::factory()->transfer()->create(['expires_at' => now()->addMinutes(8)]);
    Payment::factory()->transfer()->create(['expires_at' => now()->addMinutes(25)]);

    $this->artisan('reminders:send')->assertSuccessful();
    Notification::assertNothingSent();

    messageTemplate(TemplateKey::SessionReminder)->update(['automatic_enabled' => true]);
    messageTemplate(TemplateKey::PaymentExpiring)->update(['automatic_enabled' => true]);
    $this->artisan('reminders:send')->assertSuccessful();
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($active->application, SessionReminderNotification::class, 1);
    Notification::assertSentToTimes($payment->application, PaymentWindowReminderNotification::class, 1);
    Notification::assertCount(2);
});

/* ---- admin endpoints ---- */

test('templates can be listed, edited and previewed with validation and audit', function (): void {
    $admin = actingAsRole('super-admin');
    $welcome = messageTemplate(TemplateKey::Welcome);
    $url = "/api/v1/admin/notification-templates/{$welcome->id}";

    $this->getJson('/api/v1/admin/notification-templates?per_page=50')->assertOk()->assertJsonCount(7, 'data');
    $this->getJson('/api/v1/admin/notification-templates?filter[key]=welcome')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/notification-templates?q=certificate')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/notification-templates?sort=-key')->assertOk()->assertJsonPath('data.0.key', 'welcome');
    $this->getJson('/api/v1/admin/notification-templates?sort=updated_at')->assertOk();

    $this->patchJson($url, ['body' => 'Hi {{amount}} {{set_password_link}}'])->assertJsonValidationErrors(['body']);
    $this->patchJson($url, ['body' => 'No link here'])->assertJsonValidationErrors(['body']);
    $this->patchJson($url, ['body' => '{{set_password_link}} {{first_name}'])->assertJsonValidationErrors(['body']);
    $this->patchJson($url, ['automatic_enabled' => true])->assertJsonValidationErrors(['automatic_enabled']);
    $this->patchJson($url, ['body' => "Hi {{first_name}}\n{{set_password_link}}"])->assertOk();

    $this->postJson("{$url}/preview", ['body' => "Yo {{first_name}}\n{{set_password_link}}"])
        ->assertOk()->assertJsonPath('data.lines.0.text', 'Yo Ada')->assertJsonPath('data.lines.1.type', 'action');
    expect($welcome->refresh()->body)->toBe("Hi {{first_name}}\n{{set_password_link}}")
        ->and(auditCount('settings.template_updated', $admin->id))->toBe(1);
});

test('the channel matrix saves, refuses unavailable choices and keeps the welcome email on', function (): void {
    $admin = actingAsRole('super-admin');
    $url = '/api/v1/admin/notification-channels';

    $this->putJson($url, ['templates' => ['welcome' => ['email' => false]]])->assertJsonValidationErrors(['templates.welcome.email']);
    $this->putJson($url, ['templates' => ['welcome' => ['in_app' => true]]])->assertJsonValidationErrors(['templates.welcome.in_app']);
    $this->putJson($url, ['templates' => ['nope' => ['email' => true]]])->assertJsonValidationErrors(['templates.nope']);
    $this->putJson($url, ['templates' => ['certificate_issued' => ['email' => false, 'in_app' => true]]])->assertOk();

    expect(messageTemplate(TemplateKey::CertificateIssued)->channels)->toEqual(['email' => false, 'whatsapp' => false, 'in_app' => true])
        ->and(auditCount('settings.channels_updated', $admin->id))->toBe(1);
    $this->getJson($url)->assertOk()->assertJsonCount(7, 'data');
});

test('templates need settings.view to read and settings.update to change', function (): void {
    $template = NotificationTemplate::query()->firstOrFail();
    $url = "/api/v1/admin/notification-templates/{$template->id}";

    actingAsRole('support');
    $this->getJson($url)->assertForbidden();

    actingAsRole('admin');
    $this->getJson($url)->assertOk();
    $this->patchJson($url, ['subject' => 'X'])->assertForbidden();
    $this->putJson('/api/v1/admin/notification-channels', ['templates' => []])->assertForbidden();
});

test('the delivery log searches, filters and sorts', function (): void {
    actingAsRole('super-admin');
    $alpha = NotificationDelivery::factory()->create(['recipient' => 'alphaword', 'channel' => 'whatsapp', 'status' => 'failed', 'template_key' => 'welcome', 'created_at' => now()->subDays(5)]);
    $zulu = NotificationDelivery::factory()->create(['recipient' => 'zulu']);
    $ids = fn (string $query): array => array_column((array) $this->getJson("/api/v1/admin/notification-deliveries?{$query}")->assertOk()->json('data'), 'id');
    $day = now()->subDays(2)->toDateString();

    expect($ids('q=alphaword'))->toBe([$alpha->id])
        ->and($ids('filter[channel]=whatsapp'))->toBe([$alpha->id])
        ->and($ids('filter[status]=failed'))->toBe([$alpha->id])
        ->and($ids('filter[template]=welcome'))->toBe([$alpha->id])
        ->and($ids("filter[to]={$day}"))->toBe([$alpha->id])
        ->and($ids("filter[from]={$day}"))->toBe([$zulu->id])
        ->and($ids('sort=created_at'))->toBe([$alpha->id, $zulu->id])
        ->and($ids('sort=status'))->toBe([$alpha->id, $zulu->id])
        ->and($ids('per_page=1'))->toHaveCount(1);
});

test('staff can create, edit and delete their own templates but not built-in ones', function (): void {
    $admin = actingAsRole('super-admin');
    $base = '/api/v1/admin/notification-templates';
    $data = ['key' => 'open_day', 'name' => 'Open day', 'subject' => 'Open day', 'body' => 'Hello {{first_name}}', 'automatic_enabled' => true];

    $this->postJson($base, [...$data, 'key' => 'welcome'])->assertJsonValidationErrors(['key']);
    $this->postJson($base, [...$data, 'key' => 'Open Day'])->assertJsonValidationErrors(['key']);
    $this->postJson($base, [...$data, 'body' => 'Hi {{nope}}'])->assertJsonValidationErrors(['body']);

    $id = $this->postJson($base, $data)->assertCreated()
        ->assertJsonPath('data.name', 'Open day')
        ->assertJsonPath('data.description', null)
        ->assertJsonPath('data.system', false)
        ->assertJsonPath('data.automatic_enabled', true)
        ->assertJsonPath('data.dormant', false)
        ->json('data.id');
    $this->postJson($base, $data)->assertJsonValidationErrors(['key']);

    $this->patchJson("{$base}/{$id}", ['key' => 'other'])->assertJsonValidationErrors(['key']);
    $this->patchJson("{$base}/{$id}", ['key' => 'open_day', 'description' => 'Yearly', 'automatic_enabled' => false])
        ->assertOk()->assertJsonPath('data.description', 'Yearly');
    $this->putJson('/api/v1/admin/notification-channels', ['templates' => ['open_day' => ['in_app' => true]]])->assertOk();

    $this->deleteJson("{$base}/".messageTemplate(TemplateKey::Welcome)->id)->assertConflict();
    $this->deleteJson("{$base}/{$id}")->assertNoContent();
    $this->getJson("{$base}/{$id}")->assertNotFound();

    expect(auditCount('settings.template_created', $admin->id))->toBe(1)
        ->and(auditCount('settings.template_deleted', $admin->id))->toBe(1);
});

test('creating and deleting templates needs settings.update', function (): void {
    actingAsRole('admin');

    $this->postJson('/api/v1/admin/notification-templates', [])->assertForbidden();
    $this->deleteJson('/api/v1/admin/notification-templates/'.messageTemplate(TemplateKey::Welcome)->id)->assertForbidden();
});

test('a custom template is sent to a cohort or chosen students, once per day', function (): void {
    Notification::fake();
    $admin = actingAsRole('super-admin');
    [$application, $cohort] = allocationFixture();
    $student = User::factory()->create(['name' => 'Ada Obi']);
    $student->assignRole('student');
    Enrolment::query()->updateOrCreate(
        ['application_id' => $application->id],
        ['user_id' => $student->id, 'programme_id' => $application->programme_id, 'cohort_id' => $cohort->id, 'status' => EnrolmentStatus::Active],
    );
    $template = NotificationTemplate::query()->create(['key' => 'open_day', 'name' => 'Open day', 'subject' => 'Open day', 'body' => "Hi {{first_name}}\n{{cohort_name}}", 'channels' => ['email' => true]]);
    $url = "/api/v1/admin/notification-templates/{$template->id}/send";

    $this->postJson($url, [])->assertJsonValidationErrors(['cohort_id']);
    $this->postJson($url, ['student_ids' => [$student->id]])->assertJsonValidationErrors(['cohort_id']);
    $this->postJson($url, ['cohort_id' => $cohort->id])->assertOk()->assertJsonPath('data.queued', 1);
    $this->postJson($url, ['cohort_id' => $cohort->id])->assertOk()->assertJsonPath('data.queued', 0)->assertJsonPath('data.skipped', 1);
    Notification::assertSentToTimes($student, CustomTemplateNotification::class, 1);

    $template->update(['body' => 'Hi {{first_name}}']);
    $this->postJson($url, ['student_ids' => [$admin->id]])->assertJsonValidationErrors(['student_ids']);
    $this->postJson($url, ['student_ids' => [$student->id]])->assertOk()->assertJsonPath('data.queued', 1);

    $welcome = messageTemplate(TemplateKey::Welcome);
    $this->postJson("/api/v1/admin/notification-templates/{$welcome->id}/send", ['cohort_id' => $cohort->id])->assertConflict();
    expect(auditCount('settings.template_sent', $admin->id))->toBe(3);
});

test('a custom message renders and is logged under its own key', function (): void {
    $student = User::factory()->create(['name' => 'Ada Obi']);

    $student->notify(new CustomTemplateNotification('open_day', 'Open day', 'Hi {{first_name}}', ['email' => true]));

    expect(NotificationDelivery::query()->where('template_key', 'open_day')->value('status'))->toBe('sent');
});
