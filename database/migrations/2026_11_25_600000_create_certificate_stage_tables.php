<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Additive. Existing certificates keep working with the new columns empty.
 * No foreign keys on the new certificate columns (avoids a SQLite table rebuild).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $table): void {
            $table->uuid('enrolment_id')->nullable()->index();
            // Set only while the certificate is valid: the database allows one valid certificate per enrolment.
            $table->uuid('active_enrolment_id')->nullable()->unique();
            $table->uuid('issued_by')->nullable();
            $table->uuid('revoked_by')->nullable();
            $table->uuid('reissued_from_id')->nullable()->index();
            $table->string('pdf_path')->nullable();
        });

        Schema::create('enrolment_assessments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->unique()->constrained('enrolments')->cascadeOnDelete();
            $table->unsignedTinyInteger('completion_percent')->nullable();
            $table->unsignedTinyInteger('average_grade')->nullable();
            $table->boolean('capstone_approved')->default(false);
            $table->boolean('facilitator_recommended')->default(false);
            $table->uuid('recorded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('certificate_sequences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 40)->unique();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        // The row must exist before anything can lock it.
        DB::table('certificate_sequences')->insert([
            'id' => (string) Str::uuid7(),
            'name' => 'certificate',
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_sequences');
        Schema::dropIfExists('enrolment_assessments');

        Schema::table('certificates', function (Blueprint $table): void {
            $table->dropUnique(['active_enrolment_id']);
            $table->dropIndex(['enrolment_id']);
            $table->dropIndex(['reissued_from_id']);
            $table->dropColumn(['enrolment_id', 'active_enrolment_id', 'issued_by', 'revoked_by', 'reissued_from_id', 'pdf_path']);
        });
    }
};
