<?php

declare(strict_types=1);

use App\Enums\ScholarshipDecision;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scholarship_application_details', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')
                ->unique()
                ->constrained('applications')
                ->cascadeOnDelete();
            $table->text('motivation');
            $table->text('supporting_info');
            $table->text('financial_circumstances')->nullable();
            $table->string('document_path', 500)->nullable();
            $table->timestamp('test_link_sent_at')->nullable();
            $table->unsignedTinyInteger('test_score')->nullable();
            $table->string('decision', 20)->default(ScholarshipDecision::Pending->value)->index();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('decided_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decision_due_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scholarship_application_details');
    }
};
