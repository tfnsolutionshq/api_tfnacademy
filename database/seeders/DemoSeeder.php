<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\ClassroomPostType;
use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\FacilitatorRole;
use App\Enums\HubBookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SessionAttendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Made-up people and activity so every admin screen has something to show. Never runs in production.
 *
 * Run after the normal seeder: `php artisan db:seed --class=DemoSeeder`. Safe to run twice.
 */
class DemoSeeder extends Seeder
{
    public const DOMAIN = 'demo.example.test';

    private const STAFF = ['admin', 'admissions-officer', 'finance-officer', 'content-manager', 'hub-manager', 'support', 'instructor'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder creates made-up records and must never run in production.');
        }

        $programmes = Programme::query()->where('is_published', true)->orderBy('sort_order')->limit(3)->get();
        $spaces = HubSpace::query()->orderBy('sort_order')->get();

        if ($programmes->isEmpty() || $spaces->isEmpty()) {
            throw new RuntimeException('Run the normal seeder first: php artisan db:seed');
        }

        if (User::query()->where('email', 'admin@'.self::DOMAIN)->exists()) {
            $this->command->warn('Demo data is already there.');

            return;
        }

        // Nothing here may send a real message.
        config(['mail.default' => 'array', 'alerts.google_chat.webhook_url' => null]);

        $password = Str::password(16, symbols: false);
        $staff = [];

        foreach (self::STAFF as $role) {
            $staff[$role] = $this->user("Demo {$role}", "{$role}@".self::DOMAIN, $password, $role);
        }

        $now = CarbonImmutable::now('UTC');

        foreach ($programmes as $index => $programme) {
            $cohort = Cohort::factory()->create([
                'programme_id' => $programme->id,
                'name' => 'Demo cohort '.($index + 1),
                'status' => CohortStatus::Running,
                'start_date' => $now->subWeeks(6),
                'end_date' => $now->addWeeks(6),
                'seats_total' => 20,
                'seats_taken' => 4,
            ]);
            CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => $staff['instructor']->id, 'role' => FacilitatorRole::Lead]);

            $enrolments = [];

            foreach (range(1, 4) as $n) {
                $student = $this->user("Demo Student {$index}{$n}", "student{$index}{$n}@".self::DOMAIN, $password, 'student');
                $application = $this->application($programme, $student->name, $student->email, ApplicationStatus::Enrolled, $cohort, $now->subWeeks(7));
                $this->payment($application, PaymentStatus::Paid, $now->subWeeks(7));

                $enrolments[$n] = Enrolment::query()->updateOrCreate(['application_id' => $application->id], [
                    'programme_id' => $programme->id, 'cohort_id' => $cohort->id, 'user_id' => $student->id,
                    'status' => EnrolmentStatus::Active, 'activated_at' => $now->subWeeks(6),
                ]);
                EnrolmentAssessment::query()->create([
                    'enrolment_id' => $enrolments[$n]->id,
                    // One learner ready to certify, one at risk.
                    'completion_percent' => [1 => 96, 2 => 70, 3 => 35, 4 => 60][$n],
                    'average_grade' => 55 + $n * 8,
                    'capstone_approved' => $n === 1,
                ]);
            }

            foreach (range(1, 6) as $week) {
                $starts = $now->subWeeks(6 - $week)->subDay()->setTime(9, 0);
                $session = ClassSession::factory()->create([
                    'cohort_id' => $cohort->id, 'title' => "Week {$week}", 'starts_at' => $starts, 'ends_at' => $starts->addHours(3),
                ]);

                foreach ($enrolments as $n => $enrolment) {
                    SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $enrolment->id, 'present' => $n !== 3 || $week < 4]);
                }
            }

            ClassroomPost::factory()->create([
                'cohort_id' => $cohort->id, 'author_id' => $staff['admissions-officer']->id, 'type' => ClassroomPostType::Announcement,
                'body' => 'Welcome to your classroom.', 'posted_as_admin' => true, 'pinned_at' => $now,
            ]);

            // The next intake, with people at each earlier step.
            $next = Cohort::factory()->create(['programme_id' => $programme->id, 'name' => 'Demo intake '.($index + 1), 'seats_total' => 20]);
            $this->application($programme, "Demo Applicant {$index}", "applicant{$index}@".self::DOMAIN, ApplicationStatus::Submitted, $next, $now->subDays(2));
            $waiting = $this->application($programme, "Demo Waiting {$index}", "waiting{$index}@".self::DOMAIN, ApplicationStatus::AwaitingPayment, $next, $now->subDay());
            $this->payment($waiting, PaymentStatus::AwaitingVerification, null);
            $queued = $this->application($programme, "Demo Queued {$index}", "queued{$index}@".self::DOMAIN, ApplicationStatus::Paid, null, $now->subDays(3));
            $this->payment($queued, PaymentStatus::Paid, $now->subDays(3));
        }

        $this->scholarship($programmes->first(), $now);
        $this->hubBookings($spaces->first(), $now);

        // Shown once: the password is random and not stored anywhere readable.
        $this->command->info('Demo data created. Sign in with e.g. admin@'.self::DOMAIN." and password: {$password}");
    }

    private function user(string $name, string $email, string $password, string $role): User
    {
        $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'is_active' => true]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    private function application(Programme $programme, string $name, string $email, ApplicationStatus $status, ?Cohort $cohort, CarbonImmutable $submitted): Application
    {
        return Application::factory()->create([
            'programme_id' => $programme->id, 'cohort_id' => $cohort?->id, 'name' => $name, 'email' => $email,
            'status' => $status, 'submitted_at' => $submitted,
        ]);
    }

    private function payment(Application $application, PaymentStatus $status, ?CarbonImmutable $paidAt): void
    {
        Payment::factory()->transfer()->create([
            'application_id' => $application->id, 'status' => $status, 'paid_at' => $paidAt, 'expires_at' => null,
        ]);
    }

    private function scholarship(Programme $programme, CarbonImmutable $now): void
    {
        $scholarship = Scholarship::query()->first();

        if ($scholarship === null) {
            return;
        }

        $application = Application::factory()->scholarship($scholarship)->create([
            'programme_id' => $programme->id, 'name' => 'Demo Scholar', 'email' => 'scholar@'.self::DOMAIN,
            'status' => ApplicationStatus::Assessed, 'submitted_at' => $now->subDays(5),
        ]);
        ScholarshipApplicationDetail::factory()->create(['application_id' => $application->id, 'test_score' => 82, 'test_pass_mark' => 70]);
    }

    private function hubBookings(HubSpace $space, CarbonImmutable $now): void
    {
        foreach ([[HubBookingStatus::Requested, 3], [HubBookingStatus::Confirmed, 0], [HubBookingStatus::Paid, 1]] as $i => [$status, $days]) {
            $date = $now->addDays($days)->format('Y-m-d');

            HubBooking::factory()->create([
                'space_id' => $space->id, 'status' => $status, 'start_date' => $date, 'end_date' => $date,
                'name' => "Demo Guest {$i}", 'email' => "guest{$i}@".self::DOMAIN,
            ]);
        }
    }
}
