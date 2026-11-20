<?php

declare(strict_types=1);

use App\Enums\CohortStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cohorts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')
                ->constrained('programmes')
                ->cascadeOnDelete();
            $table->string('name');
            $table->date('start_date')->nullable()->index();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('seats_total')->default(0);
            $table->unsignedInteger('seats_reserved')->default(0);
            $table->unsignedInteger('seats_taken')->default(0);
            $table->unsignedBigInteger('fee_kobo')->nullable();
            $table->string('currency', 3)->default('NGN');
            $table->string('whatsapp_link')->nullable();
            $table->string('status')->default(CohortStatus::Draft->value)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['programme_id', 'status']);
        });

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            DB::statement(
                'ALTER TABLE cohorts ADD CONSTRAINT cohorts_seats_within_total CHECK (seats_reserved + seats_taken <= seats_total)'
            );
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER cohorts_seats_within_total_insert
                BEFORE INSERT ON cohorts
                FOR EACH ROW
                WHEN NEW.seats_reserved + NEW.seats_taken > NEW.seats_total
                BEGIN
                    SELECT RAISE(ABORT, 'cohorts_seats_within_total check failed');
                END;

                CREATE TRIGGER cohorts_seats_within_total_update
                BEFORE UPDATE ON cohorts
                FOR EACH ROW
                WHEN NEW.seats_reserved + NEW.seats_taken > NEW.seats_total
                BEGIN
                    SELECT RAISE(ABORT, 'cohorts_seats_within_total check failed');
                END;
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS cohorts_seats_within_total_insert;');
            DB::unprepared('DROP TRIGGER IF EXISTS cohorts_seats_within_total_update;');
        }

        Schema::dropIfExists('cohorts');
    }
};
