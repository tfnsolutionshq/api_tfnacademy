<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Inbox\DescribeSubmission;
use App\Actions\Inbox\SyncInboxRequest;
use App\Models\Application;
use App\Models\HubBooking;
use App\Models\InboxRequest;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Adds inbox rows for form submissions that do not have one. Sends no notifications. Safe to re-run.
 */
class BackfillInboxCommand extends Command
{
    protected $signature = 'inbox:backfill {--dry-run : Count what would be added without writing}';

    protected $description = 'Create inbox requests for existing public form submissions';

    public function handle(SyncInboxRequest $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $total = 0;

        foreach (DescribeSubmission::SOURCES as $class) {
            $model = new $class;
            $count = 0;

            $class::query()
                ->whereNotIn($model->getKeyName(), InboxRequest::withTrashed()
                    ->where('source_type', $model->getMorphClass())
                    ->select('source_id'))
                ->when($class === Application::class, static fn (Builder $query) => $query
                    ->where('consent_version', '!=', Application::CONSENT_ADMIN_RECORDED))
                ->when($class === HubBooking::class, static fn (Builder $query) => $query->whereNull('created_by'))
                ->orderBy($model->getKeyName())
                ->lazyById(200)
                ->each(static function (Model $source) use ($sync, $dryRun, &$count): void {
                    if (! $dryRun) {
                        $sync->create($source);
                    }

                    $count++;
                });

            $this->line(sprintf('%s: %d', class_basename($class), $count));
            $total += $count;
        }

        $this->info(sprintf('%s %d inbox request(s).', $dryRun ? 'Would add' : 'Added', $total));

        return self::SUCCESS;
    }
}
