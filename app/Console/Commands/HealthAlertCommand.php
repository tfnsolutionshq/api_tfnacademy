<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Alerts\GoogleChatAlerter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notices parts that stop working without raising an error: database, file storage and the queue worker.
 * It cannot notice the server or the scheduler being down; an outside uptime monitor must do that.
 */
class HealthAlertCommand extends Command
{
    protected $signature = 'alerts:health';

    protected $description = 'Check the database, file storage and queue, and alert if one is not working';

    public function handle(GoogleChatAlerter $alerter): int
    {
        foreach (['database' => $this->database(...), 'storage' => $this->storage(...), 'queue' => $this->queue(...)] as $name => $check) {
            try {
                $problem = $check();
            } catch (Throwable $e) {
                $problem = 'Check failed ('.class_basename($e).').';
            }

            if ($problem !== null) {
                $this->error("{$name}: {$problem}");
                $alerter->send("The {$name} is not working", ['Problem' => $problem], "health|{$name}");
            }
        }

        // Always succeeds: a failing exit code would raise a second alert for the same problem.
        return self::SUCCESS;
    }

    /**
     * An unreachable database throws, which the caller reports.
     */
    private function database(): null
    {
        DB::select('select 1');

        return null;
    }

    private function storage(): ?string
    {
        $disk = Storage::disk((string) config('tfn.private_media_disk', 'local'));
        $probe = 'health/'.Str::uuid()->toString();

        if (! $disk->put($probe, 'ok')) {
            return 'Files cannot be written.';
        }

        $disk->delete($probe);

        return null;
    }

    private function queue(): ?string
    {
        if (config('queue.default') !== 'database') {
            return null;
        }

        $minutes = (int) config('alerts.queue_stalled_minutes', 10);
        $waiting = DB::connection(config('queue.connections.database.connection'))
            ->table((string) config('queue.connections.database.table', 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subMinutes($minutes)->getTimestamp())
            ->count();

        return $waiting > 0 ? "{$waiting} job(s) waiting over {$minutes} minutes. Is the queue worker running?" : null;
    }
}
