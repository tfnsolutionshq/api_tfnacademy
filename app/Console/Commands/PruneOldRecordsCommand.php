<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\DataExport;
use App\Models\IdempotencyKey;
use App\Models\MediaAsset;
use App\Models\NotificationDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes records and files that are no longer needed (data minimisation). Audit logs are never touched.
 */
class PruneOldRecordsCommand extends Command
{
    public const DELIVERY_DAYS = 30;

    public const FAILED_JOB_DAYS = 30;

    public const EXPORT_DAYS = 7;

    public const TOKEN_HOURS_AFTER_EXPIRY = 24;

    protected $signature = 'data:prune';

    protected $description = 'Delete old delivery logs, export files, failed jobs, expired tokens and request keys';

    public function handle(): int
    {
        $cutoff = now()->subDays(self::DELIVERY_DAYS);

        $deliveries = NotificationDelivery::query()->where('created_at', '<', $cutoff)->delete();
        DB::table('reminder_claims')->where('created_at', '<', $cutoff)->delete();
        IdempotencyKey::query()->where('expires_at', '<', now())->delete();
        $exports = $this->exportFiles();

        $this->callSilently('queue:prune-failed', ['--hours' => self::FAILED_JOB_DAYS * 24]);
        $this->callSilently('sanctum:prune-expired', ['--hours' => self::TOKEN_HOURS_AFTER_EXPIRY]);

        $this->info("Removed {$deliveries} delivery records and {$exports} export files.");

        return self::SUCCESS;
    }

    /**
     * The export record stays as history; only the file with the financial data is destroyed.
     */
    private function exportFiles(): int
    {
        $files = MediaAsset::query()
            ->where('collection', DataExport::COLLECTION)
            ->where('created_at', '<', now()->subDays(self::EXPORT_DAYS))
            ->get();

        foreach ($files as $file) {
            Storage::disk($file->disk)->delete($file->path);
            $file->delete();
        }

        return $files->count();
    }
}
