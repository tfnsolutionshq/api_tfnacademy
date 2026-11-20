<?php

declare(strict_types=1);

use App\Enums\TalentAvailability;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->foreignUuid('programme_id')
                ->constrained('programmes')
                ->restrictOnDelete();
            $table->string('name');
            $table->string('role_title');
            $table->json('skills');
            $table->string('availability', 50)->default(TalentAvailability::OpenToFullTime->value)->index();
            $table->text('bio');
            $table->text('signature_project');
            $table->string('photo_path', 500)->nullable();
            $table->timestamp('consent_given_at')->nullable()->index();
            $table->boolean('is_published')->default(false)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_published', 'consent_given_at', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_profiles');
    }
};
