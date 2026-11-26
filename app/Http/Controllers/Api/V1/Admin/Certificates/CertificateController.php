<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Certificates;

use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Actions\Admin\Certificates\IssueCertificate;
use App\Actions\Admin\Certificates\ListCertificates;
use App\Actions\Admin\Certificates\ListReadyToCertify;
use App\Actions\Admin\Certificates\RecordAssessment;
use App\Actions\Admin\Certificates\ReissueCertificate;
use App\Actions\Admin\Certificates\RevokeCertificate;
use App\Actions\Admin\Settings\UpdateAdminSettings;
use App\Enums\CertificateStatus;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Certificates\IssueCertificateRequest;
use App\Http\Requests\Admin\Certificates\RecordAssessmentRequest;
use App\Http\Requests\Admin\Certificates\ReissueCertificateRequest;
use App\Http\Requests\Admin\Certificates\RevokeCertificateRequest;
use App\Http\Resources\Admin\CertificateResource;
use App\Http\Resources\Admin\CertificationCandidateResource;
use App\Jobs\Admin\GenerateCertificatePdf;
use App\Models\Certificate;
use App\Models\Enrolment;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CertificateController extends AdminController
{
    /**
     * Issued certificates. Requires permission: certificates.view-any.
     */
    public function index(Request $request, ListCertificates $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), CertificateResource::class);
    }

    /**
     * Requires permission: certificates.view.
     */
    public function show(Certificate $certificate): CertificateResource
    {
        return new CertificateResource($certificate->load('programme'));
    }

    /**
     * Learners ready to certify. Requires permission: certificates.view-any.
     */
    public function ready(Request $request, ListReadyToCertify $list, CertificateEligibility $eligibility): AnonymousResourceCollection
    {
        $page = ListQuery::paginate($list->query(), $request, $list->definition());
        /** @var Collection<int, Enrolment> $learners */
        $learners = collect($page->items());
        $request->attributes->set(CertificationCandidateResource::PRELOADED, $eligibility->evaluateMany($learners));

        return CertificationCandidateResource::collection($page);
    }

    /**
     * One learner's eligibility figures. Requires permission: certificates.view.
     */
    public function assessment(Enrolment $enrolment): CertificationCandidateResource
    {
        return $this->candidate($enrolment);
    }

    /**
     * Record completion, grade, capstone or recommendation. Requires permission: certificates.assess.
     */
    public function assess(RecordAssessmentRequest $request, Enrolment $enrolment, RecordAssessment $record): CertificationCandidateResource
    {
        $record->handle($this->actor($request), $enrolment, $request->validated());

        return $this->candidate($enrolment->refresh());
    }

    /**
     * Requires permission: certificates.issue.
     */
    public function store(IssueCertificateRequest $request, IssueCertificate $issue): JsonResponse
    {
        $level = $request->validated('level');

        $certificate = $issue->handle(
            $this->actor($request),
            (string) $request->validated('enrolment_id'),
            is_string($level) ? $level : null,
        );

        return $this->created(new CertificateResource($certificate->refresh()->load('programme')));
    }

    /**
     * Requires permission: certificates.revoke.
     */
    public function revoke(RevokeCertificateRequest $request, Certificate $certificate, RevokeCertificate $revoke): CertificateResource
    {
        $certificate = $revoke->handle($this->actor($request), $certificate, (string) $request->validated('reason'));

        return new CertificateResource($certificate->load('programme'));
    }

    /**
     * Requires permissions: certificates.issue, certificates.revoke.
     */
    public function reissue(ReissueCertificateRequest $request, Certificate $certificate, ReissueCertificate $reissue): JsonResponse
    {
        $holder = $request->validated('holder_name');
        $level = $request->validated('level');

        $new = $reissue->handle(
            $this->actor($request),
            $certificate,
            (string) $request->validated('reason'),
            is_string($holder) ? $holder : null,
            is_string($level) ? $level : null,
        );

        return $this->created(new CertificateResource($new->refresh()->load('programme')));
    }

    /**
     * The PDF, or 202 while it is still being generated. Requires permission: certificates.view.
     */
    public function pdf(Certificate $certificate): Response
    {
        if ($certificate->status !== CertificateStatus::Valid) {
            throw new ConflictHttpException('A revoked certificate cannot be downloaded.');
        }

        $disk = Storage::disk((string) config('tfn.private_media_disk', 'local'));
        $ready = static fn (Certificate $c): bool => $c->pdf_path !== null && $disk->exists($c->pdf_path);

        if (! $ready($certificate)) {
            // Older records and lost files are rendered on first request.
            GenerateCertificatePdf::dispatch($certificate->id);
            $certificate->refresh();
        }

        if (! $ready($certificate)) {
            return response()->json(['message' => 'The PDF is being generated. Try again shortly.'], 202);
        }

        return $disk->download((string) $certificate->pdf_path, "{$certificate->number}.pdf", ['Content-Type' => 'application/pdf']);
    }

    /**
     * Requires permission: certificates.view-any.
     */
    public function rules(CertificateEligibility $eligibility): JsonResponse
    {
        return $this->ok($eligibility->thresholds());
    }

    /**
     * Requires permission: certificates.manage-rules.
     */
    public function updateRules(Request $request, UpdateAdminSettings $update, CertificateEligibility $eligibility): JsonResponse
    {
        $validated = $request->validate([
            'min_completion' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'min_attendance' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'min_grade' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'require_capstone' => ['sometimes', 'required', 'boolean'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages(['min_completion' => 'No rules provided.']);
        }

        $values = [];

        foreach ($validated as $name => $value) {
            $values["certificates.{$name}"] = $name === 'require_capstone'
                ? filter_var($value, FILTER_VALIDATE_BOOLEAN)
                : (int) $value;
        }

        $update->handle($this->actor($request), $values);

        return $this->ok($eligibility->thresholds());
    }

    private function candidate(Enrolment $enrolment): CertificationCandidateResource
    {
        return new CertificationCandidateResource($enrolment->load(['application', 'programme', 'cohort']));
    }
}
