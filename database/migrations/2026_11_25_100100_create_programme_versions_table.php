<?php

declare(strict_types=1);

use App\Actions\Admin\Programmes\SnapshotProgramme;
use App\Models\Programme;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('programmes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['programme_id', 'version']);
        });

        $snapshot = app(SnapshotProgramme::class);

        Programme::query()->where('is_published', true)->chunkById(100, function ($programmes) use ($snapshot): void {
            foreach ($programmes as $programme) {
                $snapshot->ensureCurrent($programme);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_versions');
    }
};
