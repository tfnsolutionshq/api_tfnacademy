<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\AdminAccessSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

test('the admin access seeder grants the staff pass to staff roles only and never to instructor or student', function (): void {
    seedRolesAndPermissions();

    foreach (AdminAccessSeeder::staffRoles() as $name) {
        expect(Role::findByName($name, 'web')->hasPermissionTo('admin.access'))->toBeTrue("{$name} should hold admin.access");
    }

    foreach (['instructor', 'student'] as $name) {
        expect(Role::findByName($name, 'web')->hasPermissionTo('admin.access'))->toBeFalse("{$name} must not hold admin.access");
    }

    expect(Role::findByName('super-admin', 'web')->permissions)->toHaveCount(0);
});

test('re-running the additive seeder is idempotent and never removes permissions from existing roles', function (): void {
    seedRolesAndPermissions();

    $role = Role::findByName('support', 'web');
    $custom = Permission::query()->firstOrCreate(['name' => 'programmes.view-any', 'guard_name' => 'web']);
    $role->givePermissionTo($custom); // a matrix customisation made on the live site
    $role->revokePermissionTo('admin.access');

    AdminAccessSeeder::grant();
    AdminAccessSeeder::grant();

    $role->refresh();

    expect($role->hasPermissionTo('admin.access'))->toBeTrue()
        ->and($role->hasPermissionTo('programmes.view-any'))->toBeTrue()
        ->and(Permission::query()->where('name', 'admin.access')->count())->toBe(1);
});

test('the additive seeder does not create roles that do not exist', function (): void {
    expect(Role::query()->count())->toBe(0);

    AdminAccessSeeder::grant();

    expect(Role::query()->count())->toBe(0)
        ->and(Permission::query()->where('name', 'admin.access')->count())->toBe(1);
});

test('every catalogue permission belongs to exactly one matrix area (admin.access is managed automatically)', function (): void {
    $areas = config('admin-areas');
    $seen = [];

    foreach ($areas as $key => $area) {
        foreach (['read', 'write', 'delete'] as $level) {
            foreach ($area[$level] as $permission) {
                $seen[$permission][] = $key;
            }
        }
    }

    $catalogue = array_values(array_diff(RolesAndPermissionsSeeder::permissions(), ['admin.access']));

    expect(array_diff($catalogue, array_keys($seen)))->toBe([], 'permissions missing from config/admin-areas.php')
        ->and(array_diff(array_keys($seen), $catalogue))->toBe([], 'config/admin-areas.php lists permissions that are not in the catalogue');

    foreach ($seen as $permission => $inAreas) {
        expect($inAreas)->toHaveCount(1, "{$permission} appears in more than one area");
    }
});

test('every admin mutation route is accounted for as audited', function (): void {
    // Each of these writes an audit row, asserted in the feature test named alongside it.
    $audited = [
        'admin.files.store' => 'FilesTest',
        'admin.files.destroy' => 'FilesTest',
        'admin.notifications.read' => 'NotificationsTest',
        'admin.notifications.read-all' => 'NotificationsTest',
        'admin.settings.update' => 'SettingsTest',
        'admin.roles.store' => 'RoleMatrixTest',
        'admin.roles.matrix.update' => 'RoleMatrixTest',
        'admin.staff.store' => 'StaffManagementTest',
        'admin.staff.update' => 'StaffManagementTest',
        'admin.staff.deactivate' => 'StaffManagementTest',
        'admin.staff.activate' => 'StaffManagementTest',
        'admin.staff.roles.sync' => 'StaffManagementTest',
        'admin.staff.destroy' => 'StaffManagementTest',
        'admin.hub.hours.update' => 'HubTest',
        'admin.hub.spaces.update' => 'HubTest',
        'admin.hub.spaces.rates' => 'HubTest',
        'admin.hub.bookings.store' => 'HubTest',
        'admin.hub.bookings.confirm' => 'HubTest',
        'admin.hub.bookings.decline' => 'HubTest',
        'admin.hub.bookings.check-in' => 'HubTest',
        'admin.hub.bookings.complete' => 'HubTest',
        'admin.hub.bookings.mark-paid' => 'HubTest',
        'admin.certificates.store' => 'CertificatesTest',
        'admin.certificates.revoke' => 'CertificatesTest',
        'admin.certificates.reissue' => 'CertificatesTest',
        'admin.certificates.assessments.update' => 'CertificatesTest',
        'admin.certificates.rules.update' => 'CertificatesTest',
        'admin.certifications.store' => 'CertificatesTest',
        'admin.certifications.update' => 'CertificatesTest',
        'admin.certifications.destroy' => 'CertificatesTest',
        'admin.staff.resend-invite' => 'PeopleTest',
        'admin.students.store' => 'PeopleTest',
        'admin.students.enrolments.store' => 'PeopleTest',
        'admin.students.reset-password' => 'PeopleTest',
        'admin.students.activate' => 'PeopleTest',
        'admin.students.deactivate' => 'PeopleTest',
        'admin.facilitators.store' => 'PeopleTest',
        'admin.facilitators.resend-invite' => 'PeopleTest',
        'admin.facilitators.activate' => 'PeopleTest',
        'admin.facilitators.deactivate' => 'PeopleTest',
        'admin.facilitators.assignments.store' => 'PeopleTest',
        'admin.programmes.store' => 'ProgrammesTest',
        'admin.programmes.update' => 'ProgrammesTest',
        'admin.programmes.destroy' => 'ProgrammesTest',
        'admin.programmes.status' => 'ProgrammesTest',
        'admin.programmes.publish-version' => 'ProgrammesTest',
        'admin.programmes.curriculum' => 'ProgrammesTest',
        'admin.programmes.modules.reorder' => 'ProgrammesTest',
        'admin.programmes.certifications' => 'ProgrammesTest',
        'admin.programmes.tags' => 'ProgrammesTest',
        'admin.programmes.tools' => 'ProgrammesTest',
        'admin.programmes.website' => 'ProgrammesTest',
        'admin.cohorts.store' => 'CohortsTest',
        'admin.cohorts.update' => 'CohortsTest',
        'admin.cohorts.destroy' => 'CohortsTest',
        'admin.cohorts.open' => 'CohortsTest',
        'admin.cohorts.close' => 'CohortsTest',
        'admin.cohorts.start' => 'CohortsTest',
        'admin.cohorts.complete' => 'CohortsTest',
        'admin.cohorts.facilitators.store' => 'CohortsTest',
        'admin.cohorts.facilitators.destroy' => 'CohortsTest',
        'admin.cohorts.members.move' => 'CohortsTest',
        'admin.cohorts.sessions.store' => 'SessionsTest',
        'admin.cohorts.sessions.update' => 'SessionsTest',
        'admin.cohorts.sessions.destroy' => 'SessionsTest',
        'admin.cohorts.sessions.attendance' => 'SessionsTest',
        'admin.admissions.allocate' => 'AdmissionsTest',
        'admin.admissions.collect-cash' => 'AdmissionsTest',
        'admin.admissions.mark-transfer-paid' => 'AdmissionsTest',
        'admin.admissions.reassign-cohort' => 'AdmissionsTest',
        'admin.admissions.remind' => 'AdmissionsTest',
        'admin.admissions.renew-hold' => 'AdmissionsTest',
        'admin.scholarship-applications.award' => 'ScholarshipsTest',
        'admin.scholarship-applications.decline' => 'ScholarshipsTest',
        'admin.scholarship-applications.score' => 'ScholarshipsTest',
        'admin.scholarship-applications.send-test' => 'ScholarshipsTest',
        'admin.scholarship-test.update' => 'ScholarshipsTest',
        'admin.scholarship-test.questions.store' => 'AptitudeTestAdminTest',
        'admin.scholarship-test.questions.update' => 'AptitudeTestAdminTest',
        'admin.scholarship-test.questions.destroy' => 'AptitudeTestAdminTest',
        'admin.scholarship-test.questions.reorder' => 'AptitudeTestAdminTest',
        'admin.requests.status' => 'InboxTest',
        'admin.requests.owner' => 'InboxTest',
        'admin.requests.notes.store' => 'InboxTest',
        'admin.requests.actions' => 'InboxTest',
        'admin.payments.confirm-transfer' => 'FinanceTest',
        'admin.payments.confirm-cash' => 'Student/PaymentsTest',
        'admin.payments.exports.store' => 'FinanceTest',
        'admin.promo-codes.store' => 'PromoCodesTest',
        'admin.promo-codes.update' => 'PromoCodesTest',
        'admin.promo-codes.toggle' => 'PromoCodesTest',
        'admin.promo-codes.destroy' => 'PromoCodesTest',
        'admin.notification-templates.store' => 'NotificationTemplatesTest',
        'admin.notification-templates.update' => 'NotificationTemplatesTest',
        'admin.notification-templates.destroy' => 'NotificationTemplatesTest',
        'admin.notification-templates.send' => 'NotificationTemplatesTest',
        'admin.standard-fee.update' => 'SettingsTest',
        'admin.notification-channels.update' => 'NotificationTemplatesTest',
        'admin.content.blog.store' => 'ContentTest',
        'admin.content.blog.update' => 'ContentTest',
        'admin.content.blog.destroy' => 'ContentTest',
        'admin.content.blog.publish' => 'ContentTest',
        'admin.content.blog.unpublish' => 'ContentTest',
        'admin.content.blog.media' => 'ContentTest',
        'admin.content.stories.store' => 'ContentTest',
        'admin.content.stories.update' => 'ContentTest',
        'admin.content.stories.destroy' => 'ContentTest',
        'admin.content.stories.publish' => 'ContentTest',
        'admin.content.stories.unpublish' => 'ContentTest',
        'admin.content.stories.media' => 'ContentTest',
        'admin.content.talent.store' => 'ContentTest',
        'admin.content.talent.update' => 'ContentTest',
        'admin.content.talent.destroy' => 'ContentTest',
        'admin.content.talent.publish' => 'ContentTest',
        'admin.content.talent.unpublish' => 'ContentTest',
        'admin.content.talent.media' => 'ContentTest',
        'admin.content.careers.store' => 'ContentTest',
        'admin.content.careers.update' => 'ContentTest',
        'admin.content.careers.destroy' => 'ContentTest',
        'admin.content.careers.publish' => 'ContentTest',
        'admin.content.careers.unpublish' => 'ContentTest',
        'admin.content.faqs.store' => 'ContentTest',
        'admin.content.faqs.update' => 'ContentTest',
        'admin.content.faqs.destroy' => 'ContentTest',
        'admin.content.faqs.publish' => 'ContentTest',
        'admin.content.faqs.unpublish' => 'ContentTest',
        'admin.content.videos.store' => 'ContentTest',
        'admin.content.videos.update' => 'ContentTest',
        'admin.content.videos.destroy' => 'ContentTest',
        'admin.content.videos.publish' => 'ContentTest',
        'admin.content.videos.unpublish' => 'ContentTest',
        'admin.content.videos.media' => 'ContentTest',
        'admin.content.talent.consent' => 'ContentTest',
        'admin.content.blog-categories.store' => 'ContentTest',
        'admin.content.blog-categories.update' => 'ContentTest',
        'admin.content.blog-categories.destroy' => 'ContentTest',
        'admin.content.video-categories.store' => 'ContentTest',
        'admin.content.video-categories.update' => 'ContentTest',
        'admin.content.video-categories.destroy' => 'ContentTest',
        'admin.programme-categories.store' => 'ProgrammeCategoriesTest',
        'admin.programme-categories.update' => 'ProgrammeCategoriesTest',
        'admin.programme-categories.destroy' => 'ProgrammeCategoriesTest',
        'admin.integrations.store' => 'IntegrationsTest',
        'admin.integrations.update' => 'IntegrationsTest',
        'admin.integrations.destroy' => 'IntegrationsTest',
        'admin.cohorts.classroom.posts.store' => 'ClassroomsTest',
        'admin.cohorts.classroom.posts.like' => 'ClassroomsTest',
        'admin.programmes.learning.module.update' => 'LearningContentTest',
        'admin.programmes.learning.items.store' => 'LearningContentTest',
        'admin.programmes.learning.items.reorder' => 'LearningContentTest',
        'admin.programmes.learning.items.update' => 'LearningContentTest',
        'admin.programmes.learning.items.destroy' => 'LearningContentTest',
        'admin.programmes.learning.items.publish' => 'LearningContentTest',
        'admin.programmes.learning.items.unpublish' => 'LearningContentTest',
        'admin.assignments.submissions.grade' => 'LearningContentTest',
        'admin.programmes.learning.items.quiz.update' => 'QuizAuthoringTest',
        'admin.programmes.learning.items.quiz.questions.store' => 'QuizAuthoringTest',
        'admin.programmes.learning.items.quiz.questions.reorder' => 'QuizAuthoringTest',
        'admin.programmes.learning.items.quiz.questions.update' => 'QuizAuthoringTest',
        'admin.programmes.learning.items.quiz.questions.destroy' => 'QuizAuthoringTest',
        'admin.cohorts.classroom.posts.pin' => 'ClassroomsTest',
        'admin.cohorts.classroom.posts.unpin' => 'ClassroomsTest',
        'admin.cohorts.classroom.posts.destroy' => 'ClassroomsTest',
    ];

    $mutations = adminRoutes()
        ->filter(static fn ($route): bool => array_diff($route->methods(), ['GET', 'HEAD']) !== [])
        ->map(static fn ($route): string => (string) $route->getName())
        // POST that only renders a preview and writes nothing.
        ->reject(static fn (string $name): bool => in_array($name, ['admin.programmes.preview', 'admin.notification-templates.preview'], true))
        ->sort()->values()->all();

    $expected = array_keys($audited);
    sort($expected);

    expect($mutations)->toBe($expected, 'A new admin mutation route needs an audit record and a test; add it to this list once both exist.');
});
