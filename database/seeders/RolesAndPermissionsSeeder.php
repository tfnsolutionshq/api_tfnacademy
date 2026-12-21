<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const GUARD = 'web';

    /**
     * All granular permissions from AGENTS.md section 6.3.
     *
     * @return list<string>
     */
    public static function permissions(): array
    {
        return [
            // admin API access marker (staff pass; see AdminAccessSeeder)
            'admin.access',

            // students and facilitators
            ...AdminPeoplePermissionsSeeder::newPermissions(),

            // testimonials (stories), FAQs, videos and classrooms
            ...AdminContentPermissionsSeeder::newPermissions(),

            // users
            'users.view-any',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'users.assign-roles',

            // roles
            'roles.view-any',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'roles.assign-permissions',

            // programmes
            'programmes.view-any',
            'programmes.view',
            'programmes.create',
            'programmes.update',
            'programmes.delete',
            'programmes.publish',
            'programme-categories.manage',

            // cohorts
            'cohorts.view-any',
            'cohorts.view',
            'cohorts.create',
            'cohorts.update',
            'cohorts.delete',
            'cohorts.manage-seats',

            // enrolments
            'enrolments.view-any',

            // sessions
            'sessions.view-any',
            'sessions.view',
            'sessions.create',
            'sessions.update',
            'sessions.delete',
            'sessions.record-attendance',

            // applications
            'applications.view-any',
            'applications.view',
            'applications.update',
            'applications.change-status',
            'applications.export',
            'applications.delete',

            // scholarships
            'scholarships.view-any',
            'scholarships.view',
            'scholarships.create',
            'scholarships.update',
            'scholarships.delete',

            // scholarship-applications
            'scholarship-applications.view-any',
            'scholarship-applications.view',
            'scholarship-applications.review',
            'scholarship-applications.decide',
            'scholarship-applications.export',

            // payments
            'payments.view-any',
            'payments.view',
            'payments.confirm-transfer',
            'payments.record-cash',
            'payments.refund',
            'payments.export',
            'payments.view-receipt',

            // promo-codes
            'promo-codes.view-any',
            'promo-codes.create',
            'promo-codes.update',
            'promo-codes.delete',

            // kids-registrations
            'kids-registrations.view-any',
            'kids-registrations.view',
            'kids-registrations.update',
            'kids-registrations.export',

            // talent
            'talent.view-any',
            'talent.view',
            'talent.create',
            'talent.update',
            'talent.delete',
            'talent.publish',

            // consultations
            'consultations.view-any',
            'consultations.view',
            'consultations.update',
            'consultations.assign',
            'consultations.export',

            // certificates
            'certificates.view-any',
            'certificates.view',
            'certificates.issue',
            'certificates.revoke',
            'certificates.import',
            ...AdminCertificatePermissionsSeeder::newPermissions(),

            // blog
            'blog.view-any',
            'blog.create',
            'blog.update',
            'blog.delete',
            'blog.publish',
            'blog-categories.manage',

            // videos
            'video-categories.manage',

            // assignment review and grading
            ...AdminLearningPermissionsSeeder::newPermissions(),

            // careers
            'careers.view-any',
            'careers.create',
            'careers.update',
            'careers.delete',
            'career-applications.view-any',
            'career-applications.view',
            'career-applications.update',
            'career-applications.export',

            // hub
            'hub-spaces.manage',
            'hub-pricing.manage',
            'hub-bookings.view-any',
            'hub-bookings.view',
            'hub-bookings.confirm',
            'hub-bookings.cancel',
            'hub-bookings.export',
            ...AdminHubPermissionsSeeder::newPermissions(),

            // corporate
            'corporate-requests.view-any',
            'corporate-requests.view',
            'corporate-requests.update',
            'corporate-requests.assign',
            'corporate-requests.export',

            // contact
            'contact-messages.view-any',
            'contact-messages.view',
            'contact-messages.reply',
            'contact-messages.delete',

            // media
            'media.view-any',
            'media.upload',
            'media.delete',

            // settings
            'settings.view',
            'settings.update',
            'integrations.manage',

            // audit
            'audit-logs.view-any',

            // reports
            ...AdminReportPermissionsSeeder::newPermissions(),
        ];
    }

    /**
     * Default roles and their permission bundles from AGENTS.md section 6.4.
     *
     * @return array<string, list<string>>
     */
    public static function roles(): array
    {
        $allPermissions = self::permissions();

        $adminExcluded = [
            'roles.view-any',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'roles.assign-permissions',
            'users.assign-roles',
            'settings.update',
        ];

        return [
            // super-admin bypasses all checks via Gate::before and receives no explicit permissions.
            'super-admin' => [],

            'admin' => array_values(array_diff($allPermissions, $adminExcluded)),

            'admissions-officer' => [
                'admin.access',
                ...AdminPeoplePermissionsSeeder::newPermissions(),
                'applications.view-any',
                'applications.view',
                'applications.update',
                'applications.change-status',
                'applications.export',
                'scholarships.view-any',
                'scholarships.view',
                'scholarship-applications.view-any',
                'scholarship-applications.view',
                'scholarship-applications.review',
                'scholarship-applications.decide',
                'scholarship-applications.export',
                'kids-registrations.view-any',
                'kids-registrations.view',
                'kids-registrations.update',
                'kids-registrations.export',
                'programmes.view-any',
                'programmes.view',
                'cohorts.view-any',
                'cohorts.view',
                'cohorts.create',
                'cohorts.update',
                'cohorts.manage-seats',
                'enrolments.view-any',
                'sessions.view-any',
                'sessions.view',
                'sessions.create',
                'sessions.update',
                'sessions.record-attendance',
                'contact-messages.view-any',
                'contact-messages.view',
                'contact-messages.reply',
                ...AdminContentPermissionsSeeder::classroomPermissions(),
                ...AdminLearningPermissionsSeeder::newPermissions(),
            ],

            'finance-officer' => [
                'admin.access',
                'applications.view-any',
                'applications.view',
                'payments.view-any',
                'payments.view',
                'payments.confirm-transfer',
                'payments.record-cash',
                'payments.refund',
                'payments.export',
                'payments.view-receipt',
                'promo-codes.view-any',
                'promo-codes.create',
                'promo-codes.update',
                'promo-codes.delete',
            ],

            'content-manager' => [
                'admin.access',
                'programmes.view-any',
                'programmes.view',
                'programmes.create',
                'programmes.update',
                'programmes.delete',
                'programmes.publish',
                'programme-categories.manage',
                'blog.view-any',
                'blog.create',
                'blog.update',
                'blog.delete',
                'blog.publish',
                'blog-categories.manage',
                'video-categories.manage',
                'talent.view-any',
                'talent.view',
                'talent.create',
                'talent.update',
                ...AdminContentPermissionsSeeder::contentPermissions(),
                ...AdminContentPermissionsSeeder::contentManagerGaps(),
                'media.view-any',
                'media.upload',
                'media.delete',
            ],

            'hr-manager' => [
                'admin.access',
                'careers.view-any',
                'careers.create',
                'careers.update',
                'careers.delete',
                'career-applications.view-any',
                'career-applications.view',
                'career-applications.update',
                'career-applications.export',
            ],

            'hub-manager' => [
                'admin.access',
                ...AdminHubPermissionsSeeder::newPermissions(),
                'hub-spaces.manage',
                'hub-pricing.manage',
                'hub-bookings.view-any',
                'hub-bookings.view',
                'hub-bookings.confirm',
                'hub-bookings.cancel',
                'hub-bookings.export',
            ],

            'business-development' => [
                'admin.access',
                'consultations.view-any',
                'consultations.view',
                'consultations.update',
                'consultations.assign',
                'consultations.export',
                'corporate-requests.view-any',
                'corporate-requests.view',
                'corporate-requests.update',
                'corporate-requests.assign',
                'corporate-requests.export',
                'talent.view-any',
                'talent.view',
                'talent.create',
                'talent.update',
                'talent.delete',
                'talent.publish',
            ],

            'instructor' => [
                'programmes.view-any',
                'programmes.view',
                'cohorts.view-any',
                'cohorts.view',
                'certificates.view-any',
                'certificates.view',
            ],

            'support' => [
                'admin.access',
                'contact-messages.view-any',
                'contact-messages.view',
                'contact-messages.reply',
                'applications.view-any',
                'applications.view',
                ...AdminContentPermissionsSeeder::classroomPermissions(),
                ...AdminLearningPermissionsSeeder::newPermissions(),
            ],

            'student' => [],
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::permissions() as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => self::GUARD,
            ]);
        }

        foreach (self::roles() as $roleName => $rolePermissions) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => self::GUARD,
            ]);

            $role->syncPermissions($rolePermissions);
        }

        // Student permissions sit outside the staff catalogue above; added back after the sync.
        StudentAccessSeeder::grant();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
