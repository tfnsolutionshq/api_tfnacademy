<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent student permissions. They are deliberately outside the staff catalogue
 * (`RolesAndPermissionsSeeder::permissions()` and `config/admin-areas.php`) so the admin matrix cannot grant them.
 */
class StudentAccessSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function permissions(): array
    {
        return [
            'student.access',
            'student-profile.view',
            'student-profile.update',
            'student-payments.view',
            'student-payments.create',
            'student-cohorts.choose',
            'student-dashboard.view',
            'student-courses.view',
            'student-courses.complete',
            'student-assignments.view',
            'student-assignments.submit',
            'student-quizzes.view',
            'student-quizzes.attempt',
            'student-schedule.view',
            'student-classroom.view',
            'student-classroom.post',
            'student-classroom.like',
            'student-achievements.view',
            'student-certificates.view',
            'student-scholarships.view',
            'student-scholarships.take-test',
            'student-notifications.view',
            'student-notifications.update',
        ];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::permissions() as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->where('name', 'student')
            ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
            ->first()
            ?->givePermissionTo(self::permissions());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function run(): void
    {
        self::grant();
    }
}
