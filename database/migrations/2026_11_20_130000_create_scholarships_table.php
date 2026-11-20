<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scholarships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->unsignedTinyInteger('percent');
            $table->string('icon', 50)->nullable();
            $table->string('badge', 50)->nullable();
            $table->text('description');
            $table->json('requirements');
            $table->text('applicant_prompt');
            $table->boolean('requires_financial_circumstances')->default(false);
            $table->json('eligibility_rule')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_draft_addition')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scholarships');
    }
};
