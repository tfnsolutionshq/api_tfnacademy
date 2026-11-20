<?php

declare(strict_types=1);

namespace App\Actions\Careers;

use App\Enums\CareerApplicationStatus;
use App\Models\CareerApplication;
use App\Models\CareerRole;
use App\Notifications\CareerApplicationConfirmationNotification;
use App\Notifications\InternalCareerApplicationAlertNotification;
use App\Services\Storage\CareerCvStorage;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Records a career application, stores an optional CV privately, and dispatches queued notifications.
 */
final class CreateCareerApplication
{
    public function __construct(
        private readonly CareerCvStorage $cvStorage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(
        array $data,
        ?UploadedFile $cv = null,
        ?string $ipAddress = null,
    ): CareerApplication {
        $now = CarbonImmutable::now('UTC');
        $hasConsent = filter_var($data['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rawLink = isset($data['link']) && is_string($data['link']) ? trim($data['link']) : '';
        $roleCode = strtolower(trim((string) $data['role_code']));
        $careerRole = $roleCode !== 'general'
            ? CareerRole::query()->whereRaw('LOWER(code) = ?', [$roleCode])->first()
            : null;

        $storedCvPath = $cv !== null ? $this->cvStorage->store($cv) : null;

        try {
            $application = DB::transaction(function () use (
                $data,
                $roleCode,
                $careerRole,
                $rawLink,
                $storedCvPath,
                $hasConsent,
                $ipAddress,
                $now,
            ): CareerApplication {
                $reference = ReferenceGenerator::generate(
                    'CAR',
                    static fn (string $candidate): bool => CareerApplication::withTrashed()
                        ->where('reference', $candidate)
                        ->exists(),
                );

                return CareerApplication::query()->create([
                    'reference' => $reference,
                    'status' => CareerApplicationStatus::New,
                    'role_code' => $roleCode,
                    'career_role_id' => $careerRole?->id,
                    'name' => trim((string) $data['name']),
                    'email' => strtolower(trim((string) $data['email'])),
                    'phone' => trim((string) $data['phone']),
                    'link' => $rawLink !== '' ? $rawLink : null,
                    'cv_path' => $storedCvPath,
                    'message' => trim((string) $data['message']),
                    'consent_at' => $hasConsent ? $now : null,
                    'consent_version' => $hasConsent ? (string) config('tfn.consent_version', 'v1') : null,
                    'consent_ip' => $hasConsent ? $ipAddress : null,
                ]);
            });
        } catch (Throwable $e) {
            if ($storedCvPath !== null) {
                $disk = (string) config('filesystems.default', 'local');
                Storage::disk($disk)->delete($storedCvPath);
            }

            throw $e;
        }

        $application->notify(new CareerApplicationConfirmationNotification($application));

        $mailbox = trim((string) config('tfn.mailboxes.careers', ''));
        if ($mailbox !== '') {
            Notification::route('mail', $mailbox)
                ->notify(new InternalCareerApplicationAlertNotification($application));
        }

        return $application;
    }
}
