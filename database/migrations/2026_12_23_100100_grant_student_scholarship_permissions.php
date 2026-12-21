<?php

declare(strict_types=1);

use Database\Seeders\StudentAccessSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        StudentAccessSeeder::grant();
    }

    public function down(): void
    {
        // Deliberately a no-op: permissions are never removed from a live database.
    }
};
