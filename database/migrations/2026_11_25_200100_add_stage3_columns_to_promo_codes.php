<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Stage 3 columns on promo_codes.
 * kind: 'campaign' (default, existing behaviour) | 'scholarship' (single-use, bound to an email).
 * bound_email and application_id restrict a scholarship code to one applicant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table): void {
            $table->string('kind', 20)->default('campaign')->after('code')->index();
            $table->string('bound_email', 255)->nullable()->after('kind');
            $table->foreignUuid('application_id')
                ->nullable()
                ->after('bound_email')
                ->constrained('applications')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table): void {
            $table->dropForeign(['application_id']);
            $table->dropColumn(['kind', 'bound_email', 'application_id']);
        });
    }
};
