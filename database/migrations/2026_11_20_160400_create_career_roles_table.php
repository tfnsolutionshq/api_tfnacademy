<?php

declare(strict_types=1);

use App\Enums\CareerRoleStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('title');
            $table->string('department', 100)->index();
            $table->string('employment_type', 50);
            $table->string('location', 150);
            $table->text('summary');
            $table->json('responsibilities');
            $table->json('requirements');
            $table->string('status', 20)->default(CareerRoleStatus::Open->value)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'department', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('career_roles');
    }
};
