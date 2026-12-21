<?php

declare(strict_types=1);

use Database\Seeders\AdminLearningPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        AdminLearningPermissionsSeeder::grant();
    }

    public function down(): void
    {
        // Deliberately a no-op: permissions are never removed from a live database.
    }
};
