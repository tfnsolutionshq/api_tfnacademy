<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('programmes')->restrictOnDelete();
            $table->string('starting_point', 30);
            $table->string('name');
            $table->string('gender', 50);
            $table->date('dob');
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->string('email')->index();
            $table->string('phone', 20);
            $table->string('whatsapp', 20);
            $table->string('state', 100);
            $table->string('heard_about', 100)->nullable();
            $table->string('environment', 30);
            $table->timestamp('consent_at');
            $table->string('consent_version', 20);
            $table->string('consent_ip', 45)->nullable();
            $table->timestamps();

            $table->unique(['programme_id', 'email']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
