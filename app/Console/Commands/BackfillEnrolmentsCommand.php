<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Enrolments\SyncEnrolmentFromSeats;
use App\Enums\ApplicationStatus;
use App\Models\Application;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class BackfillEnrolmentsCommand extends Command
{
    protected $signature = 'enrolments:backfill {--dry-run : Report what would change without writing}';

    protected $description = 'Create or repair enrolments from existing applications and seat reservations (idempotent)';

    public function handle(SyncEnrolmentFromSeats $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];

        Application::query()
            ->where(function (Builder $query): void {
                $query->whereHas('seatReservations')
                    ->orWhereIn('status', [ApplicationStatus::Paid->value, ApplicationStatus::Enrolled->value]);
            })
            ->chunkById(200, function ($applications) use ($sync, $dryRun, &$counts): void {
                foreach ($applications as $application) {
                    $counts[$sync->handle($application, $dryRun)]++;
                }
            });

        $this->info(sprintf(
            '%sEnrolments: %d created, %d updated, %d unchanged, %d skipped.',
            $dryRun ? '[dry run] ' : '',
            $counts['created'],
            $counts['updated'],
            $counts['unchanged'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }
}
