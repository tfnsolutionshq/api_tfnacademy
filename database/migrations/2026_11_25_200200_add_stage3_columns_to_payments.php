<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Stage 3 columns on payments.
 * collected_by: who physically collected a cash payment.
 * note: free-text note for cash/admin-recorded payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignUuid('collected_by')
                ->nullable()
                ->after('confirmed_by')
                ->constrained('users')
                ->nullOnDelete();
            $table->text('note')->nullable()->after('collected_by');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['collected_by']);
            $table->dropColumn(['collected_by', 'note']);
        });
    }
};
