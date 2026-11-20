<?php

declare(strict_types=1);

namespace App\Actions\Applications;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use App\Enums\ScholarshipDecision;
use App\Enums\StartingPoint;
use App\Enums\TrainingEnvironment;
use App\Events\ApplicationSubmitted;
use App\Models\Application;
use App\Models\Programme;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Rules\NigerianPhone;
use App\Services\Storage\ApplicationDocumentStorage;
use App\Support\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Creates a submitted paid or scholarship application, normalising applicant contacts,
 * recording consent metadata, encrypting sensitive details, and dispatching notifications.
 */
final class CreateApplication
{
    public function __construct(
        private readonly ComputeDecisionDueDate $computeDecisionDueDate,
        private readonly ApplicationDocumentStorage $documentStorage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{application: Application, status_token: string}
     */
    public function handle(
        array $data,
        ?UploadedFile $document = null,
        ?string $ipAddress = null,
    ): array {
        $type = ApplicationType::from((string) $data['type']);

        $programme = Programme::query()
            ->published()
            ->with(['levels', 'openCohort'])
            ->where('slug', (string) $data['programme_slug'])
            ->firstOrFail();

        $scholarship = null;
        if ($type === ApplicationType::Scholarship) {
            $scholarship = Scholarship::query()
                ->active()
                ->where('code', strtolower(trim((string) $data['scholarship_code'])))
                ->firstOrFail();
        }

        $hasTwoLevels = $programme->levels->count() >= 2;
        $startingPoint = $hasTwoLevels
            ? StartingPoint::from((string) $data['starting_point'])
            : StartingPoint::Beginner;

        $normalizedPhone = NigerianPhone::normalize((string) $data['phone']);
        $rawWhatsapp = isset($data['whatsapp']) && is_string($data['whatsapp'])
            ? trim($data['whatsapp'])
            : '';
        $normalizedWhatsapp = $rawWhatsapp !== ''
            ? NigerianPhone::normalize($rawWhatsapp)
            : $normalizedPhone;

        $rawGuardianPhone = isset($data['guardian_phone']) && is_string($data['guardian_phone'])
            ? trim($data['guardian_phone'])
            : '';
        $normalizedGuardianPhone = $rawGuardianPhone !== ''
            ? NigerianPhone::normalize($rawGuardianPhone)
            : null;

        $rawGuardianName = isset($data['guardian_name']) && is_string($data['guardian_name'])
            ? trim($data['guardian_name'])
            : '';
        $guardianName = $rawGuardianName !== '' ? $rawGuardianName : null;

        $statusToken = bin2hex(random_bytes(32));
        $now = CarbonImmutable::now('UTC');

        $storedDocumentPath = null;
        if ($type === ApplicationType::Scholarship && $document !== null) {
            $storedDocumentPath = $this->documentStorage->store($document);
        }

        try {
            $application = DB::transaction(function () use (
                $data,
                $type,
                $programme,
                $scholarship,
                $startingPoint,
                $normalizedPhone,
                $normalizedWhatsapp,
                $guardianName,
                $normalizedGuardianPhone,
                $statusToken,
                $ipAddress,
                $now,
                $storedDocumentPath,
            ): Application {
                $prefix = $type === ApplicationType::Scholarship ? 'SCH' : 'TFN';
                $reference = ReferenceGenerator::generate(
                    $prefix,
                    static fn (string $candidate): bool => Application::withTrashed()
                        ->where('reference', $candidate)
                        ->exists(),
                );

                $application = Application::query()->create([
                    'reference' => $reference,
                    'type' => $type,
                    'status' => ApplicationStatus::Submitted,
                    'programme_id' => $programme->id,
                    'cohort_id' => $programme->openCohort?->id,
                    'scholarship_id' => $scholarship?->id,
                    'starting_point' => $startingPoint,
                    'name' => trim((string) $data['name']),
                    'gender' => trim((string) $data['gender']),
                    'dob' => trim((string) $data['dob']),
                    'guardian_name' => $guardianName,
                    'guardian_phone' => $normalizedGuardianPhone,
                    'email' => strtolower(trim((string) $data['email'])),
                    'phone' => $normalizedPhone,
                    'whatsapp' => $normalizedWhatsapp,
                    'state' => trim((string) $data['state']),
                    'address' => trim((string) $data['address']),
                    'education_level' => trim((string) $data['education_level']),
                    'current_status' => trim((string) $data['current_status']),
                    'heard_about' => isset($data['heard_about']) && is_string($data['heard_about']) && trim($data['heard_about']) !== ''
                        ? trim($data['heard_about'])
                        : null,
                    'environment' => TrainingEnvironment::from(strtolower(trim((string) $data['environment']))),
                    'consent_at' => $now,
                    'consent_version' => (string) config('tfn.consent_version', 'v1'),
                    'consent_ip' => $ipAddress,
                    'status_token_hash' => Application::hashStatusToken($statusToken),
                    'submitted_at' => $now,
                ]);

                if ($type === ApplicationType::Scholarship) {
                    $rawFinancial = isset($data['financial_circumstances']) && is_string($data['financial_circumstances'])
                        ? trim($data['financial_circumstances'])
                        : '';

                    ScholarshipApplicationDetail::query()->create([
                        'application_id' => $application->id,
                        'motivation' => trim((string) $data['motivation']),
                        'supporting_info' => trim((string) $data['supporting_info']),
                        'financial_circumstances' => $rawFinancial !== '' ? $rawFinancial : null,
                        'document_path' => $storedDocumentPath,
                        'decision' => ScholarshipDecision::Pending,
                        'decision_due_at' => $this->computeDecisionDueDate->handle($now),
                    ]);
                }

                return $application;
            });
        } catch (Throwable $e) {
            if ($storedDocumentPath !== null) {
                $disk = (string) config('filesystems.default', 'local');
                Storage::disk($disk)->delete($storedDocumentPath);
            }

            throw $e;
        }

        $application->load(['programme', 'cohort', 'scholarship', 'scholarshipDetail']);

        ApplicationSubmitted::dispatch($application);

        return [
            'application' => $application,
            'status_token' => $statusToken,
        ];
    }
}
