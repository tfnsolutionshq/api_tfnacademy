<?php

declare(strict_types=1);

use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 50)->unique();
            $table->string('subject');
            $table->text('body');
            $table->json('channels');
            $table->boolean('automatic_enabled')->default(false);
            $table->timestamps();
        });

        // One row per message per channel. Bodies and links are never stored.
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('notification_id');
            $table->string('template_key', 50)->index();
            $table->string('channel', 20)->index();
            $table->string('recipient_type', 100)->nullable();
            $table->uuid('recipient_id')->nullable()->index();
            $table->string('recipient', 150)->nullable();
            $table->string('status', 20)->index();
            $table->string('error', 500)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();

            // Named by hand: the generated name is longer than MySQL's 64-character limit.
            $table->unique(['notification_id', 'channel', 'recipient_id'], 'notification_deliveries_message_unique');
            $table->index('created_at');
        });

        // Stops a scheduled reminder being sent twice.
        Schema::create('reminder_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('claim_key', 120)->unique();
            $table->timestamps();
        });

        NotificationTemplateSeeder::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_claims');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_templates');
    }
};
