<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-managed programme categories: add a description and let the icon be empty.
 * Existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programme_categories', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('name');
            $table->string('icon')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        // The icon was required before; give any empty one a value so the column can be tightened again.
        DB::table('programme_categories')->whereNull('icon')->update(['icon' => '']);

        Schema::table('programme_categories', function (Blueprint $table): void {
            $table->string('icon')->nullable(false)->change();
            $table->dropColumn('description');
        });
    }
};
