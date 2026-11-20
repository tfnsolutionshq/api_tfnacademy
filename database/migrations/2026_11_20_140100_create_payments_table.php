<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique();
            $table->foreignUuid('application_id')
                ->constrained('applications')
                ->restrictOnDelete();
            $table->string('method', 20)->index();
            $table->string('status', 30)->default(PaymentStatus::Pending->value)->index();
            $table->unsignedBigInteger('fee_kobo');
            $table->unsignedBigInteger('discount_kobo')->default(0);
            $table->unsignedBigInteger('amount_due_kobo');
            $table->foreignUuid('promo_code_id')
                ->nullable()
                ->constrained('promo_codes')
                ->nullOnDelete();
            $table->string('currency', 3)->default('NGN');
            $table->string('narration', 50)->nullable()->unique();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('paid_at')->nullable()->index();
            $table->string('gateway', 30)->nullable();
            $table->string('gateway_reference', 120)->nullable()->unique();
            $table->text('gateway_payload')->nullable();
            $table->string('receipt_path', 500)->nullable();
            $table->foreignUuid('confirmed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['application_id', 'status']);
            $table->index(['method', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
