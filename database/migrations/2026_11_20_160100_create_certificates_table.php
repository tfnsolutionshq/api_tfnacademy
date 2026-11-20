<?php

declare(strict_types=1);

use App\Enums\CertificateStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 40)->unique();
            $table->string('holder_name');
            $table->foreignUuid('programme_id')
                ->constrained('programmes')
                ->restrictOnDelete();
            $table->string('level', 50);
            $table->timestamp('issued_at')->index();
            $table->string('status', 20)->default(CertificateStatus::Valid->value)->index();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
