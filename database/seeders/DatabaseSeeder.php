<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SettingSeeder::class,
            LookupOptionSeeder::class,
            FaqSeeder::class,
            ProgrammeSeeder::class,
            ScholarshipSeeder::class,
            KidsAndCorporateSeeder::class,
            BlogSeeder::class,
            CareerRoleSeeder::class,
            HubSeeder::class,
            SiteSlotSeeder::class,
        ]);

        // Made-up samples: fake graduates, quotes, certificates (which would verify as genuine) and discounts.
        if (! app()->isProduction()) {
            $this->call([
                TalentProfileSeeder::class,
                CertificateSeeder::class,
                TestimonialSeeder::class,
                PromoCodeSeeder::class,
            ]);
        }

        $email = config('tfn.initial_super_admin.email');
        $password = config('tfn.initial_super_admin.password');

        $hasCredentials = is_string($email) && trim($email) !== ''
            && is_string($password) && trim($password) !== '';

        if (! $hasCredentials) {
            if (! app()->isLocal()) {
                throw new RuntimeException(
                    'INITIAL_SUPER_ADMIN_EMAIL and INITIAL_SUPER_ADMIN_PASSWORD must be configured outside the local environment.'
                );
            }

            return;
        }

        $superAdmin = User::query()->firstOrCreate(
            ['email' => strtolower(trim($email))],
            [
                'name' => 'TFN Super Admin',
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'is_active' => true,
            ],
        );

        if (! $superAdmin->hasRole('super-admin')) {
            $superAdmin->assignRole('super-admin');
        }
    }
}
