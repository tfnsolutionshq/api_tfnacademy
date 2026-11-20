<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_requests', function (Blueprint $table): void {
            $table->foreignUuid('talent_profile_id')
                ->nullable()
                ->after('talent_id')
                ->constrained('talent_profiles')
                ->nullOnDelete();
        });

        Schema::table('career_applications', function (Blueprint $table): void {
            $table->foreignUuid('career_role_id')
                ->nullable()
                ->after('role_code')
                ->constrained('career_roles')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('career_applications', function (Blueprint $table): void {
            $table->dropForeign(['career_role_id']);
            $table->dropColumn('career_role_id');
        });

        Schema::table('consultation_requests', function (Blueprint $table): void {
            $table->dropForeign(['talent_profile_id']);
            $table->dropColumn('talent_profile_id');
        });
    }
};
